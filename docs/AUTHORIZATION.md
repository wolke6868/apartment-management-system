# Phân quyền (RBAC và quyền theo tòa nhà)

## 1. Vai trò

Schema chỉ có ba vai trò trong `users.role`. Không có `super_admin`.

| Vai trò | Phạm vi |
|---|---|
| `admin` | Toàn hệ thống |
| `manager` | Các tòa nhà được gán trong bảng `building_managers` (có thể 0, 1 hoặc nhiều) |
| `resident` | Dashboard, hóa đơn, dịch vụ, phương tiện và hồ sơ của chính mình (chỉ đọc) |

Bảng `manager_assignments` không được dùng để xét quyền.

## 2. Cơ chế chung

Hai lớp kiểm tra:

1. **Router** (`app/vanvo/config/App.php`): chỉ gọi các action nằm trong danh sách `ROUTES`. Mọi URL khác trả 404.
2. **`Auth`** (`app/vanvo/helpers/Auth.php`): kiểm tra đăng nhập, vai trò, tòa nhà và từng đối tượng.

Nguyên tắc:

- Vai trò được đọc lại từ database ở mỗi request. Tài khoản bị xóa hoặc đổi vai trò, manager bị gỡ tòa, có hiệu lực ngay ở request sau.
- Session không có user hợp lệ hoặc có vai trò không hỗ trợ thì bị hủy.
- Tòa nhà của một đối tượng luôn lấy từ database. `building_id` do client gửi chỉ để đối chiếu, không dùng để cấp quyền.
- Kiểm tra trước khi đọc hoặc ghi dữ liệu. Khi từ chối, request kết thúc ngay.
- Ẩn menu hoặc nút bấm không được coi là kiểm tra quyền.

### Phản hồi khi từ chối

| Trường hợp | Trang | JSON / AJAX |
|---|---|---|
| Chưa đăng nhập | 302 về `/users/login`, body rỗng | 401 `{"error": ...}` |
| Đã đăng nhập, thiếu quyền hoặc ngoài phạm vi | 403, trang thông báo ngắn | 403 `{"error": ...}` |
| Route hoặc đối tượng không tồn tại, ID không hợp lệ | 404 | 404 `{"error": ...}` |

Request được coi là JSON khi action là `residents/get_vehicles_json`, hoặc có header `X-Requested-With: XMLHttpRequest`, hoặc `Accept: application/json`.

Controller kiểm tra vai trò trong constructor, nên người không đủ vai trò nhận 302/403 trước khi hệ thống xét tham số hay đối tượng.

## 3. Ma trận quyền

Ký hiệu: ✔ được; **S** chỉ trong phạm vi tòa được gán; ✘ từ chối.

| Controller / action | Khách | Resident | Manager | Admin | Đọc/ghi | Nguồn ID và kiểm tra đối tượng |
|---|---|---|---|---|---|---|
| `home/index` | ✔ | ✔ | ✔ | ✔ | đọc | |
| `users/login`, `users/logout` | ✔ | ✔ | ✔ | ✔ | | `logout` chỉ nhận POST + CSRF |
| `users/profile`, `users/change_password` | ✘ | ✔ | ✔ | ✔ | ghi | Luôn là user của session |
| `dashboard/index` | ✘ | ✔ | ✔ | ✔ | đọc | Theo vai trò |
| `admin/dashboard` | ✘ | ✘ | ✘ | ✔ | đọc | |
| `portal/bills`, `portal/bill/{id}` | ✘ | ✔ | ✘ | ✘ | đọc | Chỉ hóa đơn có chủ sở hữu là tài khoản đang đăng nhập; của người khác trả 404. Xem [RESIDENT_PORTAL.md](RESIDENT_PORTAL.md) |
| `buildings/index`, `add` | ✘ | ✘ | ✘ | ✔ | đọc, ghi, upload | |
| `buildings/edit/{id}`, `delete/{id}` | ✘ | ✘ | ✘ | ✔ | ghi, upload, xóa | URL; tòa phải tồn tại |
| `managers/index`, `add` | ✘ | ✘ | ✘ | ✔ | đọc, ghi | |
| `managers/assign/{building}` | ✘ | ✘ | ✘ | ✔ | ghi | `assign_id` phải là tài khoản manager |
| `managers/import/{building?}` | ✘ | ✘ | ✘ | ✔ | import | Chỉ gán tài khoản manager |
| `managers/edit/{id}`, `update/{id}`, `delete/{id}` | ✘ | ✘ | ✘ | ✔ | ghi, upload, xóa | Đối tượng phải là manager, nếu không 404 |
| `managers/reset_password/{id}` | ✘ | ✘ | ✘ | ✔ | ghi | POST + CSRF; đối tượng phải là manager |
| `residents/reset_account/{resident}` | ✘ | ✘ | ✘ | ✔ | ghi | POST + CSRF; tài khoản phải là cư dân |
| `residents/link_building` | ✘ | ✘ | S* | ✔ | ghi | POST + CSRF; cư dân, tòa, phòng |
| `apartments/index` | ✘ | ✘ | S | ✔ | đọc | Manager chọn tòa ngoài phạm vi thì vẫn chỉ thấy tòa của mình |
| `apartments/add_bulk` | ✘ | ✘ | ✘ | ✔ | ghi | |
| `apartments/edit/{apt}` | ✘ | ✘ | S | ✔ | ghi | Tòa của căn hộ |
| `apartments/basement?building_id=` | ✘ | ✘ | S | ✔ | ghi (chỉ POST) | Tòa; `basement_id` phải thuộc đúng tòa đó |
| `apartments/dashboard/{apt}` | ✘ | ✘ | S | ✔ | đọc | Tòa của căn hộ |
| `residents/index?building_id=` | ✘ | ✘ | S | ✔ | đọc | Tòa |
| `residents/add`, `import_view` | ✘ | ✘ | S | ✔ | ghi | Tòa |
| `residents/download_sample` | ✘ | ✘ | ✔ | ✔ | đọc | File mẫu |
| `media/avatar/{user}` | ✘ | chủ sở hữu | chủ sở hữu | ✔ | đọc | Xem [UPLOAD_SECURITY.md](UPLOAD_SECURITY.md) |
| `media/building/{building}` | ✘ | S (hồ sơ của mình) | S | ✔ | đọc | Cư dân: tòa trong `resident_building` |
| `residents/import` | ✘ | ✘ | S | ✔ | import | POST + CSRF; Manager bắt buộc có tòa hoặc phòng đích; bỏ qua dòng là cư dân ngoài phạm vi hoặc trùng tài khoản sẵn có |
| `residents/assign/{apt}`, `assign_direct` | ✘ | ✘ | S | ✔ | ghi | Căn hộ; cư dân phải thuộc tòa của căn hộ (cả admin) |
| `residents/detail/{apt}` | ✘ | ✘ | S | ✔ | đọc | Căn hộ; chỉ hiện xe trong phạm vi |
| `residents/confirm_payment`, `save_management` | ✘ | ✘ | S | ✔ | ghi | `room_id` |
| `residents/save_utility` | ✘ | ✘ | S | ✔ | ghi | `room_id`; đơn giá nước theo tòa, chỉ admin đổi được |
| `residents/save_services` | ✘ | ✘ | S | ✔ | ghi | Căn hộ và mọi dịch vụ phải cùng tòa |
| `residents/edit/{resident}`, `delete/{resident}` | ✘ | ✘ | S* | ✔ | ghi, xóa | Manager phải quản lý **tất cả** tòa mà bất kỳ bản ghi nào gắn với cư dân |
| `residents/unassign/{resident}` | ✘ | ✘ | S | ✔ | ghi | Mọi phòng đang đứng tên cư dân phải trong phạm vi |
| `residents/add_vehicle` | ✘ | ✘ | S | ✔ | ghi | Hầm → tòa; cư dân và `building_id` phải khớp |
| `residents/delete_vehicle/{id}` | ✘ | ✘ | S | ✔ | xóa (POST) | Tòa của xe và của hầm; cư dân chủ xe trong phạm vi |
| `residents/get_vehicles_json/{resident}` | ✘ | ✘ | S | ✔ | đọc (JSON) | Cư dân; chỉ trả xe trong phạm vi |
| `services/index?building_id=`, `add` | ✘ | ✘ | S | ✔ | đọc, ghi | Tòa |
| `services/update`, `delete/{id}` | ✘ | ✘ | S | ✔ | ghi, xóa | Tòa của dịch vụ; không chuyển dịch vụ sang tòa khác |

### Cư dân và tòa nhà

Quan hệ được lưu ở ba nơi và có thể lệch nhau. Ứng dụng chỉ duy trì `resident_building`, nên:

- **Cấp quyền:** chỉ `resident_building`. Đọc cư dân cần ít nhất một tòa liên kết thuộc phạm vi.
- **Siết quyền:** sửa, xóa còn xét cả `residents.building_id` và `apartments.resident_id`. Có bản ghi trỏ ra ngoài phạm vi thì từ chối.
- **Gỡ phòng:** cần liên kết hợp lệ và mọi phòng đang đứng tên đều thuộc phạm vi.
- **Gán phòng (mọi vai trò, kể cả admin):** cư dân phải liên kết với tòa của phòng trước.
- Không có liên kết nào thì chỉ admin thao tác được. Dòng liên kết trùng lặp không mở rộng quyền.
- Xe: cả tòa của xe và tòa của hầm phải trong phạm vi.
- Trang tầng hầm: manager không thấy tên, SĐT, phòng của chủ xe không có liên kết với tòa đó.

Để thêm cư dân đã có vào tòa thứ hai, dùng chức năng **thêm cư dân** tại tòa đó với đúng số điện thoại, rồi xác nhận liên kết (`residents/link_building`). Không tạo hồ sơ mới và không cập nhật hồ sơ cũ. Manager chỉ liên kết được khi quản lý mọi tòa gắn với cư dân.

Khi một tài khoản đang buộc đổi mật khẩu, router chặn mọi action trừ `users/change_password` và `users/logout`.

### Liên kết tài khoản

Trùng SĐT hoặc email không phải bằng chứng danh tính: không vai trò nào tạo được hồ sơ cư dân mới gắn với tài khoản sẵn có. Chi tiết: [AUTHENTICATION.md](AUTHENTICATION.md), mục 9.

### URL tương thích

`residents/assign_manager/{id}` và `residents/detail_manager/{id}` được các redirect có sẵn sử dụng nhưng không có method tương ứng. Trước đây router rơi về `index`; nay được khai báo rõ là bí danh của `assign` và `detail`.

## 4. Cách dùng helper

```php
// Trong constructor: chặn theo vai trò
Auth::requireRole(Auth::ADMIN, Auth::MANAGER);

// Trong action: chặn theo đối tượng, nhận lại dòng dữ liệu đã kiểm tra
$room = Auth::requireApartment($_POST['room_id'] ?? null);

// Hai đối tượng trong một thao tác phải cùng tòa
$service = Auth::requireService($_POST['id'] ?? null);
Auth::allow((int)$service->building_id === (int)$room->building_id);
```

Các hàm khác: `requireLogin`, `requireBuilding`, `requireBasement`, `requireVehicle`, `requireResident` (đọc), `requireResidentControl` (sửa, xóa), `requireResidentInBuilding`, `filterVehicles`, `isAdmin`.

## 5. Quy tắc khi thêm action mới

1. Khai báo trong `App::ROUTES` kèm HTTP method. Action không khai báo thì không gọi được từ URL. Method và CSRF: [HTTP_SECURITY.md](HTTP_SECURITY.md).
2. Đặt `requireRole` ở constructor, siết thêm trong action nếu cần.
3. Với mỗi ID nhận từ URL, query, body hoặc hidden input: gọi guard tương ứng và dùng ID lấy từ kết quả.
4. Kiểm tra mọi đối tượng liên quan **trước** lệnh ghi đầu tiên.
5. Không lấy vai trò, user ID hay building ID của client làm căn cứ.
6. Chưa xác định được quyền thì từ chối và ghi vào mục 7.
7. Thêm trường hợp được phép và bị từ chối vào `scripts/test-authorization.ps1`.

## 6. File PHP nội bộ

Toàn bộ `app/vanvo/` bị chặn truy cập HTTP bằng `app/vanvo/.htaccess` (`Require all denied`); `require`/`include` của PHP không bị ảnh hưởng. `app/.htaccess` chặn thêm các file `.ht*`.

Yêu cầu cấu hình Apache 2.4:

- `mod_authz_core`, `mod_rewrite`.
- `AllowOverride All` (tối thiểu `AuthConfig` cho phần chặn) trên thư mục `app`. Nếu `AllowOverride None`, `.htaccess` bị **bỏ qua mà không báo lỗi**.
- Web server khác Apache (nginx, PHP built-in server) không đọc `.htaccess`, phải cấu hình chặn riêng.

Sau khi cài trên máy mới, chạy `test-internal-access.ps1`.

## 7. Chạy test

```powershell
.\scripts\start-db.ps1
.\scripts\start-web.ps1
.\scripts\test-authorization.ps1             # bị từ chối đúng cách
.\scripts\test-authorization-positive.ps1    # thao tác hợp lệ, phạm vi cư dân, liên kết tài khoản
.\scripts\test-internal-access.ps1           # truy cập trực tiếp file nội bộ
```

Chỉ chạy với instance test.

| Script | Dữ liệu |
|---|---|
| `test-authorization.ps1` | **Nạp lại seed** trước và sau khi chạy |
| `test-authorization-positive.ps1` | Không reset; tạo fixture riêng (`ZZFX`, SĐT `0999…`), chỉ xóa fixture, đối chiếu checksum cuối |
| `test-internal-access.ps1` | Chỉ đọc |

Kết quả ngày 2026-12-24 (sau phần xác thực; số liệu lịch sử, kết quả hiện tại xem [TESTING.md](TESTING.md) và README):

| Bộ test | Kết quả |
|---|---|
| `test-authorization.ps1` | 412/412 (398 ca cũ và 14 ca cho ba route mới) |
| `test-authorization-positive.ps1` | 81/81 |
| `test-internal-access.ps1` | 124/124 (thêm ba helper mới) |
| `test-upload-security.ps1` | 239 PASS, 1 BLOCKED |
| `smoke-test.ps1` | 38 PASS, 2 FAIL (T15, T42) |

## 8. Quyết định thiết kế về phân quyền

1. Người đã đăng nhập nhưng thiếu quyền nhận 403.
2. Đơn giá nước toàn hệ thống chỉ admin sửa; manager chỉ đọc. Đơn giá theo từng tòa được bổ sung ở đợt cải tiến hóa đơn sau đó.
3. Manager chỉ sửa, xóa cư dân khi quản lý tất cả tòa liên quan.
4. Manager không tự thêm hoặc chuyển cư dân từ tòa ngoài phạm vi.
5. Admin chỉ gán phòng khi cư dân đã có quan hệ với tòa.
6. Quản lý Managers chỉ tác động tài khoản role `manager`.
7. Route không tồn tại trả 404.
8. Trang chủ không hiển thị thông tin database.

## 9. Giới hạn chưa xử lý

Bảo mật:

- Method, CSRF, XSS và header: xem [HTTP_SECURITY.md](HTTP_SECURITY.md). Upload file: xem [UPLOAD_SECURITY.md](UPLOAD_SECURITY.md). Đăng nhập và mật khẩu: xem [AUTHENTICATION.md](AUTHENTICATION.md).
- Chưa có quy trình xác minh danh tính khi liên kết hồ sơ cư dân.
- Form thêm cư dân cho phép email trùng tài khoản khác (tạo tài khoản mới, không liên kết).

Nghiệp vụ: các lỗi hóa đơn, chỉ số nước, biển số trùng và dashboard căn hộ đã sửa trong đợt cải tiến hóa đơn, xem [BILLING_LOGIC.md](BILLING_LOGIC.md). Còn lại:

- Cổng cư dân (chỉ đọc) đã thay dữ liệu ghi cứng, xem [RESIDENT_PORTAL.md](RESIDENT_PORTAL.md).
- Import cư dân không có ngày sinh hoặc CCCD hợp lệ thì dòng đó thất bại (được đếm, không để lại tài khoản).
