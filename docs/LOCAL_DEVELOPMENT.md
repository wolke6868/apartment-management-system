# Cài đặt và chạy trên máy cục bộ

Chỉ dùng để chạy thử và test trên máy của bạn. Toàn bộ dữ liệu là giả lập. Ứng dụng chỉ nghe ở `127.0.0.1`.

## 1. Cần có sẵn

| Phần mềm | Đã kiểm thử | Ghi chú |
|---|---|---|
| Windows 10/11, Windows PowerShell 5.1 | Windows 11 | |
| XAMPP (PHP, Apache, MariaDB) | PHP 8.2.12, Apache 2.4.58, MariaDB 10.4.32 | PHP từ 8.1, có `pdo_mysql`, `mbstring`, `fileinfo`, `gd`, `openssl`, Argon2id. Ổ đĩa nào cũng được |
| Git | | để clone |
| Microsoft Edge | | chỉ cần cho test trình duyệt |

Script **không cài gì vào hệ thống**, không sửa biến môi trường, không sửa cấu hình XAMPP, không đụng tới MariaDB/MySQL đã cài (port 3306, mật khẩu root của nó). Không cần bật gì trong XAMPP Control Panel: script chỉ mượn file chương trình của XAMPP để chạy một Apache và một MariaDB riêng cho project.

## 2. Clone, setup, chạy

```powershell
git clone https://github.com/wolke6868/apartment-management-system.git
cd apartment-management-system
Set-ExecutionPolicy -Scope Process RemoteSigned   # nếu PowerShell chặn script; chỉ áp dụng cho cửa sổ này
.\scripts\setup-local.ps1
```

| Tham số | Khi nào dùng | Mặc định |
|---|---|---|
| `-XamppRoot D:\xampp` | XAMPP không được tự tìm thấy | `\xampp` đầu tiên trên các ổ đĩa |
| `-DbPort 3308` | port database đã bị chiếm | 3307 |
| `-WebPort 8089` | port web đã bị chiếm | 8088 |
| `-DataDir D:\data\apartment` | muốn để database chỗ khác | `.data\mariadb` trong project |
| `-NoStart` | chỉ chuẩn bị, chưa mở web | |

Setup lần lượt: kiểm tra phần mềm và port → tạo cấu hình riêng với mật khẩu ngẫu nhiên → khởi tạo database riêng → import schema → nạp dữ liệu demo → tạo thư mục ảnh → mở web và in địa chỉ.

Chạy lại được: không ghi đè cấu hình, không xóa database, không nạp lại dữ liệu khi đã có tài khoản.

## 3. Đăng nhập

Địa chỉ mặc định: <http://127.0.0.1:8088/Apartment/users/login>

| Vai trò | Email | Khóa trong `.local\demo-accounts.ini` |
|---|---|---|
| admin | `admin@example.test` | `admin` |
| manager (Demo Tower A / B) | `manager.a@example.test`, `manager.b@example.test` | `manager_a`, `manager_b` |
| resident (Tower A, A, B) | `resident1@example.test` … `resident3@example.test` | `resident1` … `resident3` |

Mật khẩu được sinh riêng trên máy bạn, nằm trong `.local\demo-accounts.ini`. Mở file để xem; đừng commit hay gửi đi. Xác thực và phiên: [AUTHENTICATION.md](AUTHENTICATION.md).

Dữ liệu demo có hóa đơn đứng tên `resident2` và `resident3`; `resident1` chưa có hóa đơn nào (hóa đơn cũ của phòng A-101 cố ý không gán chủ sở hữu, xem [RESIDENT_PORTAL.md](RESIDENT_PORTAL.md)).

Bản demo không cấu hình thanh toán: không có tài khoản ngân hàng và không tạo mã QR.

## 4. Dừng và chạy lại

```powershell
.\scripts\stop-local.ps1     # dừng đúng Apache và MariaDB của project này
.\scripts\start-local.ps1    # mở lại
```

Server không tự chạy lại sau khi khởi động lại máy. Không tắt `mysqld` bằng Task Manager, và không tự khởi động `mysqld.exe` bằng `Start-Process`: thiếu stdin/stdout/stderr thì bảng hệ thống bị hỏng.

## 5. Test

```powershell
.\scripts\test-all.ps1 -Quick   # lint + smoke
.\scripts\test-all.ps1          # toàn bộ; THAY toàn bộ dữ liệu demo
```

Chi tiết: [TESTING.md](TESTING.md).

## 6. Cấu hình

| Nơi | Nội dung | Commit? |
|---|---|---|
| `config\*.example` | mẫu cấu hình | có |
| `.local\env.ini` | đường dẫn XAMPP, port, datadir (xem `config\env.ini.example`) | không |
| `.local\test-root.cnf` | tài khoản quản trị của **database riêng** (chỉ script dùng) | không |
| `.local\app-db.ini` | user database của ứng dụng (chỉ `SELECT, INSERT, UPDATE, DELETE`) | không |
| `.local\demo-accounts.ini` | mật khẩu tài khoản demo | không |
| `.local\media\` | ảnh upload (đổi bằng `.local\media.ini`) | không |
| `.data\mariadb\` | file database (hoặc `db_datadir`) | không |
| `.runtime\` | log, session, file tạm, cấu hình server sinh ra từ `scripts\templates\` | không |

Ứng dụng đọc `db_port` và `web_port` từ `.local\env.ini`; database luôn là `apartment_test` trên `127.0.0.1`, `URLROOT` là `http://127.0.0.1:<web_port>/Apartment`. Thiếu `app-db.ini` thì trả HTTP 500 với thông báo chung, chi tiết trong log PHP.

**Lớp bảo vệ database của bạn:** script và ứng dụng từ chối port 3306; script từ chối datadir nằm trong XAMPP; trước mỗi thao tác quản trị, server đang trả lời phải đúng port, đúng datadir, và datadir phải có file `.apartment-instance` ghi đúng đường dẫn của bản clone này.

## 7. Sự cố thường gặp

| Triệu chứng | Cách xử lý |
|---|---|
| `Port … is used by another program` | chọn port khác trong `.local\env.ini`; nếu đổi `db_port` thì sửa cả dòng `port=` trong `.local\test-root.cnf`; chạy lại setup |
| XAMPP ở ổ khác, không tìm thấy | `-XamppRoot <thư mục>`, hoặc `xampp_root` trong `.local\env.ini` |
| Chuyển thư mục project sang chỗ khác | dừng server trước; sửa đường dẫn trong `<datadir>\.apartment-instance` |
| Database tạo trước khi có file đánh dấu | tạo `<datadir>\.apartment-instance`, nội dung là đường dẫn đầy đủ của project |
| Muốn dữ liệu demo như mới | `.\scripts\seed-db.ps1` (thay toàn bộ dòng trong database của project) |
| Trang lỗi | xem `.runtime\logs\php-error.log`, `apache-error.log`; database: `<datadir>\mariadb-test.err` |

Kiểm tra ứng dụng đang nối database nào: `php scripts\check-db.php` (dùng `php.exe` trong thư mục XAMPP nếu `php` không có trong `PATH`).

## 8. Nâng cấp database đã có

Database mới chỉ cần `schema.sql` (setup tự làm). Database cũ: sao lưu rồi chạy `.\scripts\migrate-db.ps1`; xem [database/migrations/README.md](../database/migrations/README.md). Migration 002 buộc tài khoản còn dùng MD5 phải cấp lại mật khẩu (`php scripts\reset-password.php <email admin>`); migration 005 dừng nếu có hóa đơn trỏ tới căn hộ không còn tồn tại.

Tháng của hóa đơn và chỉ số nước demo tính theo ngày nạp seed, nên sang tháng mới cần nạp lại.

## 9. Giới hạn

- Môi trường cục bộ, HTTP, không phải cấu hình triển khai thật. Xem [SECURITY_REVIEW.md](SECURITY_REVIEW.md).
- Đường dẫn URL cố định là `/Apartment` (`app\.htaccess`).
- PHP dùng `php.ini` của XAMPP; log, session, thư mục tạm chuyển vào `.runtime\`, `allow_url_fopen=Off`, `display_errors=Off`, `upload_max_filesize=5M`, `post_max_size=8M`.
- Schema lấy từ dump cũ của hệ thống gốc, chưa đối chiếu với database đang vận hành nào.
- Thư viện frontend nằm trong `app\public\vendor\`, không cần Internet: [THIRD_PARTY_DEPENDENCIES.md](THIRD_PARTY_DEPENDENCIES.md).
