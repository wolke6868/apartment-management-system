# Bảo mật HTTP: method, CSRF, XSS và header

## 1. Thứ tự xử lý một request

`vanvo/config/App.php`:

1. Route không có trong `App::ROUTES` → 404. Alias và chữ hoa/thường được chuẩn hóa **trước** bước này.
2. Tài khoản đang bị buộc đổi mật khẩu chỉ vào được `users/change_password` và `users/logout`.
3. Constructor của controller kiểm tra vai trò (401/403).
4. Method không được phép → 405 kèm header `Allow`. So khớp chính xác; không đọc `X-HTTP-Method-Override` hay trường `_method`.
5. Mọi `POST` phải có CSRF token hợp lệ, nếu không → 403. Ngoại lệ duy nhất: `users/logout` khi phiên đã hết (không còn gì để bảo vệ).
6. Action chạy, kiểm tra quyền theo đối tượng rồi mới ghi.

## 2. Ma trận route và method

"Ghi" là ghi dữ liệu nghiệp vụ. `GET` luôn kèm `HEAD`. Quyền theo vai trò và tòa nhà: [AUTHORIZATION.md](AUTHORIZATION.md).

| Route | Method | Loại | Ghi gì khi POST | Nơi gọi |
|---|---|---|---|---|
| `home/index` | GET | đọc công khai | | URL gốc |
| `users/login` | GET, POST | công khai / tạo phiên | phiên, bộ đếm đăng nhập, nâng hash cũ | form đăng nhập |
| `users/logout` | POST | phiên | hủy phiên | nút đăng xuất |
| `users/profile` | GET, POST | sửa, upload | `users` | form hồ sơ |
| `users/change_password` | GET, POST | sửa | `users` | form đổi mật khẩu |
| `dashboard/index`, `admin/dashboard` | GET | đọc | | menu |
| `apartments/index`, `apartments/dashboard/{id}` | GET | đọc | | menu (`dashboard` đang lỗi, xem mục 9) |
| `apartments/add_bulk` | GET, POST | tạo | `apartments` | form tạo phòng |
| `apartments/edit/{id}` | GET, POST | sửa | `apartments` | form phòng |
| `apartments/basement` | GET, POST | đọc / tạo, sửa | `basements` | nút "Khởi tạo/Đồng bộ hầm xe", form cấu hình |
| `buildings/index` | GET | đọc | | menu |
| `buildings/add`, `buildings/edit/{id}` | GET, POST | tạo, sửa, upload | `buildings` | form |
| `buildings/delete/{id}` | POST | xóa | `buildings` | nút xóa |
| `managers/index`, `managers/edit/{id}` | GET | đọc | | menu |
| `managers/assign/{building}` | GET, POST | gán, gỡ, tạo | `building_managers`, `users` | form, nút |
| `managers/add` | GET, POST | tạo | `users` | form |
| `managers/import[/{building}]` | POST | import | `users`, `building_managers` | form CSV |
| `managers/update/{id}` | POST | sửa, upload | `users`, `building_managers` | form |
| `managers/delete/{id}` | POST | xóa | `users`, `building_managers` | nút xóa |
| `managers/reset_password/{id}` | POST | cấp mật khẩu | `users` | nút |
| `residents/index`, `detail/{room}`, `import_view`, `download_sample` | GET | đọc | | menu, liên kết |
| `residents/get_vehicles_json/{resident}` | GET | đọc (JSON) | | `fetch` ở danh sách cư dân |
| `residents/assign/{room}` | GET, POST | gán, tạo | `apartments`, `residents`, `users` | form, nút |
| `residents/assign_direct` | POST | gán | `apartments` | hộp thoại chọn phòng |
| `residents/add` | GET, POST | tạo | `residents`, `users`, `resident_building` | form |
| `residents/edit/{id}` | GET, POST | sửa, thêm xe | `residents`, `vehicles` | form |
| `residents/delete/{id}` | POST | xóa | `residents` và bản ghi liên quan | nút xóa |
| `residents/unassign/{id}` | POST | gỡ phòng | `apartments` | nút |
| `residents/link_building` | POST | liên kết | `resident_building`, `apartments` | trang xác nhận |
| `residents/reset_account/{id}` | POST | cấp mật khẩu | `users` | nút |
| `residents/import` | POST | import | `residents`, `users`, `apartments` | form CSV |
| `residents/confirm_payment` | POST | xác nhận thanh toán | `bills` | hộp thoại xác nhận |
| `residents/save_utility` | POST | ghi số | `utility_readings`, `utility_prices` | form nước |
| `residents/save_services` | POST | đăng ký, hủy dịch vụ | `apartment_services` | hộp thoại dịch vụ |
| `residents/save_management` | POST | sửa | `apartments` | form phí quản lý |
| `residents/add_vehicle` | POST | tạo | `vehicles` | hộp thoại xe |
| `residents/delete_vehicle/{id}` | POST | xóa | `vehicles` | nút xóa xe |
| `services/index` | GET | đọc | | menu |
| `services/add`, `services/update`, `services/delete/{id}` | POST | tạo, sửa, xóa | `services` | form, nút |
| `media/avatar/{user}`, `media/building/{id}` | GET | đọc | | thẻ `img` |

Alias: `residents/assign_manager` → `assign`, `residents/detail_manager` → `detail` (cùng chính sách với action đích).

### Thay đổi phiên và dữ liệu vận hành

Request `GET` vẫn có thể cập nhật **phiên** (thời điểm hoạt động cuối, xóa phiên đã bị thu hồi, thông báo flash đã hiển thị). Đăng nhập cập nhật bộ đếm `login_throttle`. Đây không phải dữ liệu nghiệp vụ; test so sánh checksum mọi bảng trừ `login_throttle`.

## 3. CSRF

- Token: `bin2hex(random_bytes(32))` trong `$_SESSION['csrf_token']`, so sánh bằng `hash_equals`.
- Gắn với phiên; được thay khi đăng nhập và đổi mật khẩu; mất khi đăng xuất.
- Chỉ nhận trong body `POST` (`csrf_token`). Token đặt trong URL bị bỏ qua. Không gửi ra dịch vụ ngoài, không ghi log.
- Thiếu, rỗng, sai hoặc của phiên khác → HTTP 403, không ghi gì.
- `POST` không mang cookie phiên (ví dụ form từ trang khác, do `SameSite=Lax`) không nhận cookie mới hay cookie hết hạn, nên không ghi đè được phiên đang đăng nhập.
- Một số controller vẫn gọi `Csrf::validate()` lần nữa; thừa nhưng vô hại.

## 4. Thêm một action mới

1. Khai báo trong `App::ROUTES` kèm method. Action ghi dữ liệu: `'POST'`, hoặc `'GET POST'` và chỉ ghi trong nhánh `REQUEST_METHOD == 'POST'`. **Router không phát hiện được lệnh ghi nằm ở nhánh `GET`.**
2. Form: `method="post"` và `<?php Csrf::field(); ?>`. Request bằng script: gửi `csrf_token` trong body.
3. Kiểm tra quyền theo [AUTHORIZATION.md](AUTHORIZATION.md).
4. Kiểm tra kiểu dữ liệu bằng `Input::int`, `Input::amount`, `Input::text`, `Input::oneOf`.
5. Quay về trang trước bằng `$this->redirectBackOr('/...')`, không dùng thẳng `HTTP_REFERER`.
6. Thêm ca vào `scripts/test-csrf.ps1`.

## 5. Escape khi xuất dữ liệu

Escape **lúc in ra**, không escape trước khi lưu database.

| Ngữ cảnh | Cách làm |
|---|---|
| Nội dung HTML, giá trị thuộc tính (luôn có dấu nháy) | `e($value)` |
| Giá trị JavaScript trong `<script>` | `js($value)` |
| Dữ liệu cho handler `on...` | đặt vào `data-*` bằng `e()` hoặc `e(js())`, handler đọc `this.dataset` |
| Số trong handler | `(int)$id` |
| URL | chỉ ghép `URLROOT` với đường dẫn cố định và ID số nguyên; ảnh lấy từ `MediaStorage::*Url` |
| Tham số URL do người dùng gửi | ép về số bằng `Auth::id()` trước khi dùng |
| JSON endpoint | `Content-Type: application/json`; không encode HTML trong giá trị |
| CSS | chỉ số tính ở server và hằng số |

Không có chỗ nào đưa dữ liệu người dùng vào URL có scheme tùy ý.

## 6. DOM an toàn

- Tạo phần tử bằng `createElement`, gán dữ liệu bằng `textContent` hoặc thuộc tính cố định, gắn sự kiện bằng `addEventListener`.
- `innerHTML` chỉ được gán **một chuỗi hằng**. Không dùng `insertAdjacentHTML`, `outerHTML`, `document.write`, `eval`, `.html()`.
- Thông báo (flash, alert) hiển thị bằng `textContent`.
- DataTables đọc các ô đã escape trong DOM; Selectize dùng hàm `escape` của nó.
- `test-xss.ps1` kiểm tra các quy tắc này trên mã nguồn view.

## 7. Header

`helpers/SecurityHeaders.php`, áp dụng cho mọi phản hồi PHP (file tĩnh do Apache phục vụ không có các header này):

| Header | Giá trị |
|---|---|
| `X-Content-Type-Options` | `nosniff` |
| `X-Frame-Options` | `DENY` |
| `Referrer-Policy` | `same-origin` (trang cấp mật khẩu: `no-referrer`) |
| `Content-Security-Policy` | xem dưới |
| `Cache-Control` | `no-store, no-cache, must-revalidate` (ảnh: `private, no-store`) |
| `X-Powered-By` | bị xóa |

```text
default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline';
img-src 'self' data: blob:; font-src 'self';
connect-src 'self' https://provinces.open-api.vn;
form-action 'self'; frame-ancestors 'none'; object-src 'none'; base-uri 'self'
```

`index.php` tắt `display_errors`, không phụ thuộc `php.ini` của server.

### CSP làm được gì và chưa làm được gì

- Chặn: script, style, font, ảnh từ host khác; `eval`; gửi dữ liệu bằng `fetch` hoặc form tới host lạ (trừ API địa giới); nhúng trang vào khung.
- **Không chặn:** mã inline bị chèn vào trang, vì còn `'unsafe-inline'`. CSP này **không phải** lớp chống XSS; lớp đó vẫn là escape khi xuất (mục 5, 6).
- `'self'` tính theo địa chỉ đang mở. Tài nguyên được ghép từ `URLROOT`, nên phải truy cập đúng host trong `URLROOT` (`127.0.0.1`, không phải `localhost`).

Nonce không dùng được lúc này: view còn nhiều handler `on...=` và `style=` inline, nonce không áp dụng cho chúng. Lộ trình (đề xuất cho nhiệm vụ 013):

1. Chuyển `<script>` inline ra file `.js`, thay `on...=` bằng `addEventListener`.
2. Thử `Content-Security-Policy-Report-Only` với `script-src 'self'` (không gửi report ra ngoài).
3. Bật chính thức; sau đó chuyển `style=` ra file CSS và siết `style-src`.
4. Khi có HTTPS thật: thêm HSTS.

## 8. Cách kiểm thử

Chạy trên console UTF-8 (`test-authentication.ps1` đọc schema bằng `git show`; code page khác làm hỏng chữ tiếng Việt và gây 1 ca fail giả).

```powershell
.\scripts\start-db.ps1
.\scripts\start-web.ps1
.\scripts\test-csrf.ps1              # method + CSRF cho mọi action ghi
.\scripts\test-xss.ps1               # output stored/reflected, flash, JSON, quy tắc mã nguồn
.\scripts\test-sql-input.ps1         # chuỗi SQL trong ID, bộ lọc, đăng nhập, trường văn bản
.\scripts\test-browser-security.ps1  # Edge headless, chặn mọi host ngoài 127.0.0.1
```

Cả bốn **nạp lại seed**. Kết quả: [SECURITY_REVIEW.md](SECURITY_REVIEW.md). Test trình duyệt kiểm tra hành vi, **không** kiểm tra bố cục giao diện.

## 9. Giới hạn và action chưa xử lý

Lỗi nghiệp vụ có sẵn, chưa sửa:

- `apartments/dashboard/{id}` lỗi fatal (T15); dashboard cư dân dùng số liệu ghi cứng (T42). Nút "thanh toán" và "thêm dịch vụ" ở dashboard cư dân chỉ là giả lập, không gửi request.
- Trang `managers/assign` không bao giờ hiện nút gỡ quản lý: `ManagerModels::getAllManagers()` không trả `building_ids`. Route `POST` (`remove_id`) vẫn hoạt động và được test.
- `confirm_payment` vẫn nhận số tiền và tháng từ client (chỉ kiểm tra định dạng). Server phải tự tính hóa đơn: để P1.
- `confirm_payment` gửi tháng dạng `Y-m` nhưng trang chi tiết cư dân đọc hóa đơn theo `m-Y`, nên trạng thái thanh toán hiển thị sai (có từ trước, chưa sửa).
- `residents/save_utility` luôn lưu `water_old = 0`.
- Form sửa cư dân (manager) có lựa chọn giới tính "Khác" trong khi cột chỉ nhận "Nam", "Nữ".
- `views/residents/detail_adminViews.php`, `ApartmentsControllers::updateManagementPrice` không được dùng.

Bảo mật còn lại:

- CSP chưa chặn script inline (mục 7).
- Một action ghi mới đặt trong nhánh `GET` sẽ không bị router chặn (mục 4).
- Kiểm tra dữ liệu đầu vào mới ở mức kiểu và độ dài cho số tiền, số, trạng thái, loại xe; chưa kiểm tra đầy đủ hồ sơ cư dân (CCCD, ngày sinh).
- Chưa test trên HTTPS.
