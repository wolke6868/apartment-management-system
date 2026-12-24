# Môi trường phát triển và test cục bộ

Chỉ dùng để test trên máy cục bộ. Toàn bộ dữ liệu là giả lập.

## 1. Yêu cầu môi trường

| Thành phần | Phiên bản / đường dẫn |
|---|---|
| Windows, Windows PowerShell 5.1 | |
| PHP | 8.2.12, `E:\xampp\php` |
| Apache | 2.4.58, `E:\xampp\apache` (chỉ dùng binary và module) |
| MariaDB | 10.4.32, `E:\xampp\mysql\bin` (chỉ dùng binary) |

Không cần cài thêm phần mềm. Không cần bật Apache trong XAMPP Control Panel.

## 2. Đường dẫn

| Nội dung | Đường dẫn |
|---|---|
| Project root | `E:\dev\apartment-repo` |
| Source code | `E:\dev\apartment-repo\app` |
| Schema, seed | `database\schema.sql`, `database\seed_demo.sql` |
| Script | `scripts\` |
| Datadir MariaDB test | `E:\dev\mariadb-test` |
| Bí mật cục bộ (không commit) | `.local\` |
| Log, session, PID (không commit) | `.runtime\` |

`.local\` được tạo từ file mẫu trong `config\`:

| File trong `.local\` | File mẫu | Nội dung |
|---|---|---|
| `test-root.cnf` | `config\test-root.cnf.example` | Tài khoản quản trị của **instance test** (chỉ script dùng) |
| `app-db.ini` | `config\app-db.ini.example` | User và mật khẩu database của ứng dụng (không phải root) |
| `demo-accounts.ini` | `config\demo-accounts.ini.example` | Mật khẩu riêng cho từng tài khoản demo |

```powershell
.\scripts\init-local-config.ps1
```

Script tạo các file còn thiếu với mật khẩu ngẫu nhiên, không ghi đè file đã có. Có thể tự chép file mẫu và thay `CHANGE_ME` (mật khẩu chỉ gồm chữ và số).

Nếu `demo-accounts.ini` còn ở dạng cũ (một khóa `password`), sao lưu rồi xóa nó và chạy lại script. `app-defaults.ini` không còn được dùng.

Ứng dụng không có mật khẩu dự phòng: thiếu `app-db.ini` thì trả HTTP 500 với thông báo chung, chi tiết nằm trong log PHP.

> **Đường dẫn cố định:** script và cấu hình giả định project ở `E:\dev\apartment-repo`, XAMPP ở `E:\xampp`, datadir test ở `E:\dev\mariadb-test`. Ở máy khác, sửa `scripts\common.ps1`, `scripts\mariadb-test.ini`, `scripts\httpd-test.conf`.
## 3. Khởi động và dừng

Chạy trong PowerShell tại project root:

```powershell
.\scripts\start-db.ps1     # MariaDB test, 127.0.0.1:3307
.\scripts\start-web.ps1    # Apache test, 127.0.0.1:8088

.\scripts\stop-web.ps1
.\scripts\stop-db.ps1
```

Nếu PowerShell chặn script, chạy `Set-ExecutionPolicy -Scope Process RemoteSigned` trong cửa sổ đó.

`stop-db.ps1` chỉ dừng khi PID, file cấu hình, port 3307 và datadir đều đúng là instance test. Service `mysql` (port 3306) không bị đụng tới. Không tắt `mysqld` bằng Task Manager.

**Không khởi động `mysqld.exe` bằng `Start-Process` trực tiếp.** Khi thiếu stdin/stdout/stderr, bảng hệ thống Aria bị hỏng (`Bad file descriptor`, `Index for table ... is corrupt`). Luôn dùng `start-db.ps1`.

## 4. Truy cập

URL: <http://127.0.0.1:8088/Apartment/users/login>

| Vai trò | Email | Phạm vi |
|---|---|---|
| admin | `admin@example.test` | Toàn bộ |
| manager | `manager.a@example.test` | Demo Tower A |
| manager | `manager.b@example.test` | Demo Tower B |
| resident | `resident1@example.test`, `resident2@example.test` | Tower A |
| resident | `resident3@example.test` | Tower B |

Mật khẩu của từng tài khoản nằm trong `.local\demo-accounts.ini` (`admin`, `manager_a`, `manager_b`, `resident1`–`resident3`). Xác thực và phiên: xem [AUTHENTICATION.md](AUTHENTICATION.md).

> **Cảnh báo khi dùng trình duyệt:** các trang vẫn tải tài nguyên ngoài (jsDelivr, Google Fonts, cdnjs, DataTables, jQuery, picsum, freepik, via.placeholder, provinces.open-api.vn). Muốn chạy hoàn toàn cục bộ thì chặn request ngoài trước khi mở ứng dụng.

**Thanh toán:** bản demo không cấu hình thanh toán. Không có tài khoản ngân hàng và không tạo mã QR.
## 5. Cấu hình database

File `app\vanvo\config\config.php`:

- `DB_HOST` = `127.0.0.1;port=3307`. `Database.php` ghép chuỗi này vào DSN PDO.
- `DB_NAME` = `apartment_test`.
- `DB_USER`, `DB_PASS`: đọc từ `.local\app-db.ini`.
- `URLROOT` = `http://127.0.0.1:8088/Apartment`.

User ứng dụng chỉ có `SELECT, INSERT, UPDATE, DELETE` trên `apartment_test`.

## 6. Kiểm tra port và database đang dùng

```powershell
E:\xampp\php\php.exe scripts\check-db.php
Get-NetTCPConnection -State Listen | ? LocalPort -in 3306,3307,8088
```

`check-db.php` phải in `db: apartment_test`, `port: 3307`, datadir `E:\dev\mariadb-test\` và `OK`.

Không dựa vào dòng "kết nối thành công" ở trang chủ.

## 7. Import schema và nạp seed

```powershell
.\scripts\setup-db.ps1   # tạo database, user; import schema nếu database đang trống
.\scripts\seed-db.ps1    # nạp lại dữ liệu demo (thay toàn bộ dòng trong apartment_test)
```

Cả hai script từ chối chạy nếu server không phải instance test. Tháng của hóa đơn và chỉ số nước tính theo ngày nạp seed, nên sang tháng mới cần nạp lại.

Database đã có từ trước được nâng cấp bằng migration (sao lưu trước):

```powershell
.\scripts\migrate-db.ps1
```

Migration 002 buộc mọi tài khoản còn dùng MD5 (kể cả admin) phải cấp lại mật khẩu; khôi phục admin:

```powershell
E:\xampp\php\php.exe scripts\reset-password.php <email admin>
```

Migration 005 (chủ sở hữu hóa đơn) dừng lại nếu có hóa đơn trỏ tới căn hộ không còn tồn tại; xem [database/migrations/README.md](../database/migrations/README.md).

Database mới chỉ cần `schema.sql`. `seed-db.ps1` cần `php` trong `PATH` để băm mật khẩu demo.

### Dựng lại từ đầu

Chỉ cần khi `E:\dev\mariadb-test` chưa tồn tại:

1. `.\scripts\init-local-config.ps1`
2. `E:\xampp\mysql\bin\mysql_install_db.exe --datadir=E:\dev\mariadb-test --port=3307 --password=<mật khẩu trong .local\test-root.cnf>` (không dùng `--service`).
3. `start-db.ps1` → `setup-db.ps1` → `seed-db.ps1`.
## 8. Smoke test

```powershell
.\scripts\smoke-test.ps1
```

Chỉ gọi `127.0.0.1`, không tự theo redirect, không tải tài nguyên phụ. Kết quả lưu ở `.runtime\logs\smoke-results.csv`. Kết quả baseline ngày 2026-12-22: 25 PASS, 13 FAIL, 2 BLOCKED. Sau khi sửa phân quyền (2026-12-24): 38 PASS, 2 FAIL (T15, T42). Sau khi sửa nghiệp vụ (2026-12-24): 39 PASS, 1 FAIL (T42: dashboard cư dân chưa hoàn thiện). Sau cổng cư dân (2026-12-24): 40 PASS, 0 FAIL; T42 kiểm tra tổng chưa thanh toán của chính cư dân.

Cổng cư dân: `.\scripts\test-resident-portal.ps1` và `.\scripts\test-browser-resident.ps1` ([RESIDENT_PORTAL.md](RESIDENT_PORTAL.md)).

```powershell
.\scripts\test-authorization.ps1
```

Test phân quyền, xem [AUTHORIZATION.md](AUTHORIZATION.md) (gồm cả hai bộ test khác). Script này **nạp lại seed** trước và sau khi chạy.

```powershell
.\scripts\test-authentication.ps1
```

Test xác thực và phiên, xem [AUTHENTICATION.md](AUTHENTICATION.md). Cũng **nạp lại seed**.

```powershell
.\scripts\verify-sanitization.ps1
```

Kiểm tra không còn thông tin ngân hàng, mật khẩu hay hash trên giao diện, tài khoản mới có mật khẩu tạm riêng, và lỗi cấu hình không lộ thông tin. Script tạo hai tài khoản tạm rồi **nạp lại seed**, và đổi tạm `.local\app-db.ini` rồi khôi phục.

```powershell
.\scripts\test-upload-security.ps1
```

Test upload, ảnh riêng tư và CSV, xem [UPLOAD_SECURITY.md](UPLOAD_SECURITY.md). Cũng **nạp lại seed**.

```powershell
.\scripts\test-browser-forms.ps1
E:\xampp\php\php.exe scripts\check-media-storage.php
```

Test form trên Edge headless (chỉ `127.0.0.1`) và kiểm tra media chỉ đọc.

```powershell
.\scripts\test-csrf.ps1
.\scripts\test-xss.ps1
.\scripts\test-sql-input.ps1
.\scripts\test-browser-security.ps1
```

Test method, CSRF, XSS và header, xem [HTTP_SECURITY.md](HTTP_SECURITY.md). Cả bốn **nạp lại seed**. Thư viện frontend nằm trong `app\public\vendor\`, không cần Internet: [THIRD_PARTY_DEPENDENCIES.md](THIRD_PARTY_DEPENDENCIES.md). Tổng kết bảo mật: [SECURITY_REVIEW.md](SECURITY_REVIEW.md).

**Giới hạn của Apache test:** `display_errors` tắt (xem lỗi trong `.runtime\logs\php-error.log`), `upload_max_filesize` 5M, `post_max_size` 8M, vượt thì HTTP 413. Sau khi đổi `httpd-test.conf` phải khởi động lại Apache test. Chi tiết, sao lưu và khôi phục media: [UPLOAD_SECURITY.md](UPLOAD_SECURITY.md).

Ảnh upload được lưu ở `.local\media\` (đổi bằng `.local\media.ini`, mẫu `config\media.ini.example`). Sao lưu thư mục này cùng với database. PHP cần extension `fileinfo`, `gd`, `exif`.

Kiểm tra tài khoản mồ côi (chỉ đọc): `E:\xampp\php\php.exe scripts\check-orphan-accounts.php`. Quy trình xử lý và cấp tài khoản cư dân: [AUTHENTICATION.md](AUTHENTICATION.md).

## 9. Log

| Log | Đường dẫn |
|---|---|
| PHP | `.runtime\logs\php-error.log` |
| Apache | `.runtime\logs\apache-error.log`, `apache-access.log` |
| MariaDB test | `E:\dev\mariadb-test\mariadb-test.err`, `.runtime\logs\mysqld-console.log` |
| Sự kiện MariaDB | Windows Event Viewer → Application, nguồn `MariaDB` |

### Nâng cấp database test đã có (migration 004)

Database tạo trước PROMPT 011B cần sao lưu rồi chạy `.\scripts\migrate-db.ps1`; cài mới bằng `schema.sql` đã có sẵn.
Dữ liệu demo (`seed-db.ps1`) có hóa đơn đã phát hành (kỳ này và kỳ trước), đã thu và hóa đơn cũ cần xác minh.

## 10. Lỗi đã biết của ứng dụng (chưa sửa)

Phân quyền và quyền theo tòa nhà đã được sửa, xem [AUTHORIZATION.md](AUTHORIZATION.md).

- Dashboard cư dân hiển thị dữ liệu ghi cứng, không đọc database.
- `HomeControllers` không tự kiểm tra kết nối; thông báo "thành công" chỉ có nghĩa là trang không dừng vì lỗi.

## 11. Giới hạn của môi trường test

- Schema lấy từ dump cũ, **chưa đối chiếu** với database đang chạy trên port 3306.
- PHP dùng `php.ini` của XAMPP, với log, session, thư mục tạm chuyển vào `.runtime\` và `allow_url_fopen=Off`.
- Apache test chỉ nạp các module cần cho ứng dụng, có thể ít hơn Apache XAMPP.
- Test trình duyệt kiểm tra hành vi (JavaScript, form, upload, CSV), không kiểm tra bố cục giao diện. Nghiệp vụ được test bằng `scripts/test-billing.ps1` và `scripts/test-business-logic.ps1` (cũng nạp lại seed), xem [BILLING_LOGIC.md](BILLING_LOGIC.md).
- Server không tự chạy lại sau khi khởi động lại máy.
