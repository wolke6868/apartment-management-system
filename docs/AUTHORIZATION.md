# Phân quyền (RBAC và quyền theo tòa nhà)

## 1. Vai trò

Schema chỉ có ba vai trò trong `users.role`. Không có `super_admin`.

| Vai trò | Phạm vi |
|---|---|
| `admin` | Toàn hệ thống |
| `manager` | Các tòa nhà được gán trong bảng `building_managers` (có thể 0, 1 hoặc nhiều) |
| `resident` | Dashboard và hồ sơ của chính mình |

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
| `users/login`, `users/logout` | ✔ | ✔ | ✔ | ✔ | | |
| `users/profile`, `users/change_password` | ✘ | ✔ | ✔ | ✔ | ghi | Luôn là user của session |
| `dashboard/index` | ✘ | ✔ | ✔ | ✔ | đọc | Theo vai trò |
| `admin/dashboard` | ✘ | ✘ | ✘ | ✔ | đọc | |
| `buildings/index`, `add` | ✘ | ✘ | ✘ | ✔ | đọc, ghi, upload | |
| `buildings/edit/{id}`, `delete/{id}` | ✘ | ✘ | ✘ | ✔ | ghi, upload, xóa | URL; tòa phải tồn tại |
| `managers/index`, `add` | ✘ | ✘ | ✘ | ✔ | đọc, ghi | |
| `managers/assign/{building}` | ✘ | ✘ | ✘ | ✔ | ghi | `assign_id` phải là tài khoản manager |
| `managers/import/{building?}` | ✘ | ✘ | ✘ | ✔ | import | Chỉ gán tài khoản manager |
| `managers/edit/{id}`, `update/{id}`, `delete/{id}` | ✘ | ✘ | ✘ | ✔ | ghi, upload, xóa | Đối tượng phải là manager, nếu không 404 |
| `apartments/index` | ✘ | ✘ | S | ✔ | đọc | Manager chọn tòa ngoài phạm vi thì vẫn chỉ thấy tòa của mình |
| `apartments/add_bulk` | ✘ | ✘ | ✘ | ✔ | ghi | |
| `apartments/edit/{apt}` | ✘ | ✘ | S | ✔ | ghi | Tòa của căn hộ |
| `apartments/basement?building_id=` | ✘ | ✘ | S | ✔ | ghi (kể cả GET) | Tòa; `basement_id` phải thuộc đúng tòa đó |
| `apartments/dashboard/{apt}` | ✘ | ✘ | S | ✔ | đọc | Tòa của căn hộ |
| `residents/index?building_id=` | ✘ | ✘ | S | ✔ | đọc | Tòa |
| `residents/add`, `import_view` | ✘ | ✘ | S | ✔ | ghi | Tòa |
| `residents/download_sample` | ✘ | ✘ | ✔ | ✔ | đọc | File mẫu |
| `residents/import` | ✘ | ✘ | S | ✔ | import | Manager bắt buộc có tòa hoặc phòng đích; dòng trùng cư dân ngoài phạm vi bị bỏ qua |
| `residents/assign/{apt}`, `assign_direct` | ✘ | ✘ | S | ✔ | ghi | Căn hộ; cư dân phải thuộc tòa của căn hộ (cả admin) |
| `residents/detail/{apt}` | ✘ | ✘ | S | ✔ | đọc | Căn hộ; chỉ hiện xe trong phạm vi |
| `residents/confirm_payment`, `save_management` | ✘ | ✘ | S | ✔ | ghi | `room_id` |
| `residents/save_utility` | ✘ | ✘ | S | ✔ | ghi | `room_id`; đơn giá nước chỉ admin đổi được |
| `residents/save_services` | ✘ | ✘ | S | ✔ | ghi | Căn hộ và mọi dịch vụ phải cùng tòa |
| `residents/edit/{resident}`, `delete/{resident}` | ✘ | ✘ | S* | ✔ | ghi, xóa | Manager phải quản lý **tất cả** tòa của cư dân |
| `residents/unassign/{resident}` | ✘ | ✘ | S | ✔ | ghi | Mọi phòng đang đứng tên cư dân phải trong phạm vi |
| `residents/add_vehicle` | ✘ | ✘ | S | ✔ | ghi | Hầm → tòa; cư dân và `building_id` phải khớp |
| `residents/delete_vehicle/{id}` | ✘ | ✘ | S | ✔ | xóa (GET) | Tòa của xe và của hầm |
| `residents/get_vehicles_json/{resident}` | ✘ | ✘ | S | ✔ | đọc (JSON) | Cư dân; chỉ trả xe trong phạm vi |
| `services/index?building_id=`, `add` | ✘ | ✘ | S | ✔ | đọc, ghi | Tòa |
| `services/update`, `delete/{id}` | ✘ | ✘ | S | ✔ | ghi, xóa | Tòa của dịch vụ; không chuyển dịch vụ sang tòa khác |

Cư dân "thuộc" một tòa khi có liên kết trong `resident_building`, hoặc `residents.building_id`, hoặc đứng tên căn hộ của tòa đó.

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

1. Khai báo trong `App::ROUTES`. Method không khai báo thì không gọi được từ URL.
2. Đặt `requireRole` ở constructor, siết thêm trong action nếu cần.
3. Với mỗi ID nhận từ URL, query, body hoặc hidden input: gọi guard tương ứng và dùng ID lấy từ kết quả.
4. Kiểm tra mọi đối tượng liên quan **trước** lệnh ghi đầu tiên.
5. Không lấy vai trò, user ID hay building ID của client làm căn cứ.
6. Chưa xác định được quyền thì từ chối và ghi vào mục 7.
7. Thêm trường hợp được phép và bị từ chối vào `scripts/test-authorization.ps1`.

## 6. Chạy test

```powershell
.\scripts\start-db.ps1
.\scripts\start-web.ps1
.\scripts\test-authorization.ps1
```

Chỉ chạy với `apartment_test` trên instance test. Script **nạp lại seed** trước và sau khi chạy, tạo thêm dữ liệu giả cho các trường hợp biên (manager chưa được gán, manager nhiều tòa, cư dân thuộc hai tòa). Request bị từ chối chỉ đạt khi status đúng, body không có dữ liệu và checksum mọi bảng không đổi. Kết quả ở `.runtime\logs\authz-results.csv`.

`smoke-test.ps1` còn một kỳ vọng cũ khác với thiết kế hiện tại: T43 chờ 302 khi resident mở `/apartments`, nay là 403.

## 7. Giới hạn và vấn đề chưa giải quyết

### Đã chọn mặc định từ chối, cần quyết định nghiệp vụ

- **Đơn giá nước:** ứng dụng cập nhật mọi dòng `utility_prices` (ảnh hưởng mọi tòa) nên chỉ admin được đổi. Manager vẫn lưu được chỉ số nước.
- **Cư dân thuộc nhiều tòa:** manager chỉ quản lý một phần thì xem được nhưng không sửa, xóa hồ sơ.
- **Cư dân đã có ở tòa khác (theo SĐT):** manager không tự thêm vào tòa của mình; cần admin.
- **Cư dân chưa gắn tòa nào:** chỉ admin thao tác được.

### Ngoài phạm vi lần sửa này

- CSRF chưa đầy đủ; `delete_vehicle` và đồng bộ hầm vẫn ghi dữ liệu bằng GET.
- Chưa sửa XSS, kiểm tra file upload, đăng nhập (đổi session ID, thông báo lỗi) và lưu mật khẩu.
- Thêm cư dân hoặc import có thể liên kết hồ sơ mới với tài khoản sẵn có trùng SĐT/email. Cần xử lý trước khi dashboard cư dân đọc dữ liệu thật.
- `confirm_payment` vẫn nhận số tiền và tháng từ client.
- File PHP trong `app/vanvo/` vẫn gọi trực tiếp được qua web server vì không qua router; nên chặn ở cấu hình web server.
- Một số redirect cũ dùng `HTTP_REFERER` mà không kiểm tra có giá trị hay không.
