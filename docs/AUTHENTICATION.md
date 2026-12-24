# Xác thực và bảo mật phiên

Phân quyền (vai trò, phạm vi tòa nhà) xem [AUTHORIZATION.md](AUTHORIZATION.md).

## 1. Kiến trúc

| Thành phần | Trách nhiệm |
|---|---|
| `helpers/PasswordHelper.php` | Nơi duy nhất băm, kiểm tra, sinh và đánh giá mật khẩu |
| `helpers/Email.php` | Quy tắc duy nhất cho email đăng nhập |
| `helpers/SessionHelper.php` (lớp `Session`) | Cấu hình cookie, hết hạn, đăng nhập, đăng xuất |
| `helpers/Auth.php` | Đọc lại tài khoản từ database ở mỗi request, loại phiên không còn hợp lệ |
| `config/App.php` | Chặn mọi trang khi tài khoản đang buộc đổi mật khẩu |
| `models/UserModels.php` | Đường duy nhất tạo tài khoản và ghi `users.password` |
| `models/LoginThrottleModels.php` | Giới hạn số lần thử, lưu trong database |
| `controllers/UsersControllers.php` | Đăng nhập, đăng xuất, đổi mật khẩu |

Cột trong `users`: `password varchar(255)`, `salt` (chỉ còn dùng cho MD5 cũ), `must_change_password`, `reset_required`, `temp_password_expires_at`, `password_changed_at`, `auth_version`. Bảng mới: `login_throttle`, `schema_migrations`.

## 2. Thuật toán băm

- **Argon2id**, `memory_cost = 65536` KiB, `time_cost = 3`, `threads = 1`, qua `password_hash` / `password_verify` / `password_needs_rehash`. Salt do PHP tự sinh.
- Dự phòng khi runtime không có Argon2id: **bcrypt** cost 12; mật khẩu quá 72 byte bị từ chối, không cắt ngầm.
- Đo trên máy phát triển (PHP 8.2.12, 12 luồng CPU, 2026-12-24):

| Tham số | Băm | Kiểm tra |
|---|---|---|
| Argon2id 19 MiB, t=2 | 38 ms | 53 ms |
| **Argon2id 64 MiB, t=3 (đang dùng)** | 150 ms | 128 ms |
| bcrypt cost 12 | 210 ms | |

Mỗi lần kiểm tra dùng 64 MiB RAM. Máy chủ thật cần đo lại.

## 3. Chính sách mật khẩu

Áp dụng cho mật khẩu do người dùng đặt:

- Ít nhất 15 ký tự (chưa có MFA), tối đa 128 ký tự.
- Không yêu cầu chữ hoa, số, ký hiệu. Không bắt đổi định kỳ.
- Giữ nguyên khoảng trắng, Unicode, ký tự đặc biệt; không trim, không lọc.
- Từ chối: chuỗi lặp, dãy bàn phím/số, danh sách `helpers/common-passwords.txt`, từ phổ biến đệm số, mật khẩu chủ yếu là email/SĐT/tên của chính mình.
- Mật khẩu mới phải khác mật khẩu hiện tại (nên không dùng lại được mật khẩu tạm).

## 4. Tạo và kích hoạt tài khoản

Không còn mật khẩu ban đầu dùng chung.

| Người tạo | Tài khoản | Kết quả |
|---|---|---|
| Admin | manager (form, gán tòa, CSV), cư dân (form, CSV) | Mật khẩu tạm ngẫu nhiên 20 ký tự cho từng tài khoản |
| Manager | cư dân | Không có mật khẩu dùng được (`!unset`, `reset_required = 1`); admin phải cấp |
| Admin | cư dân không có email | Không đăng nhập được cho đến khi admin cấp (dùng email của hồ sơ) |

Mật khẩu tạm:

- Chỉ hiển thị **một lần**, ngay trong phản hồi POST cho admin (`Cache-Control: no-store`). Không lưu bản rõ, không vào session, URL, log.
- Hết hạn sau 72 giờ (`TEMP_PASSWORD_HOURS`), phải đổi ở lần đăng nhập đầu.
- Mất hoặc lỡ tải lại trang thì không xem lại được: cấp mật khẩu mới cho từng tài khoản (nút trong trang sửa manager / sửa cư dân).

Admin chuyển mật khẩu cho người dùng bằng kênh riêng, ngoài ứng dụng. Ứng dụng không gửi email/SMS.

### Quy trình cấp tài khoản cư dân

1. Manager thêm cư dân vào tòa được giao. Tài khoản ở trạng thái chờ, chưa đăng nhập được.
2. Admin xác minh người đó ngoài hệ thống.
3. Admin mở trang sửa cư dân, bấm **Kích hoạt / đặt lại mật khẩu đăng nhập**, chuyển mật khẩu tạm.
4. Cư dân đăng nhập và bắt buộc đổi mật khẩu, sau đó dùng dashboard và hồ sơ.

Cấp lại thì mật khẩu tạm trước mất hiệu lực. Manager không cấp được mật khẩu.

Manager được phân công vào tòa bằng nút gán trong danh sách của admin; hệ thống không ghép tài khoản theo số điện thoại.

## 5. Đổi mật khẩu bắt buộc

Khi `must_change_password = 1`, router chỉ cho `users/change_password` và `users/logout`. Trang khác trả 302 về trang đổi mật khẩu; AJAX/JSON trả 403.

Đổi thành công: lưu hash mới, đặt `password_changed_at`, xóa cờ và hạn, tăng `auth_version` (mọi phiên khác mất hiệu lực), cấp session ID mới. User bị đổi luôn là user của phiên; ID gửi từ trình duyệt bị bỏ qua.

## 6. Dữ liệu cũ, tài khoản hỏng và khôi phục admin

| Giá trị đang lưu | Xử lý |
|---|---|
| Argon2 / bcrypt đầy đủ | Dùng bình thường; băm lại nếu tham số cũ |
| MD5 + salt, **mọi vai trò, kể cả admin** | Migration đặt `reset_required` (002); không đăng nhập được cho đến khi có mật khẩu tạm mới |
| Bcrypt bị cắt, chuỗi sai định dạng | `reset_required`; không bao giờ so sánh được |

Lý do: mật khẩu cũ có thể là mật khẩu mặc định dùng chung đã lộ, còn mật khẩu tự đổi bị lưu thành bcrypt cắt cụt. Không phân biệt an toàn được.

Mã kiểm tra MD5 vẫn còn cho trường hợp người vận hành đã xác minh và chủ động để `reset_required = 0` (và cho fixture test). Đăng nhập kiểm tra `reset_required` trước, nên nhánh này không bỏ qua được trạng thái reset. Đăng nhập thành công theo nhánh này vẫn nâng hash và buộc đổi mật khẩu.

### Khôi phục admin bằng CLI

Sau migration, admin cũ phải được cấp lại mật khẩu từ máy chủ:

```powershell
E:\xampp\php\php.exe scripts\reset-password.php <email admin>
```

- Chỉ chạy được từ dòng lệnh, chỉ cho tài khoản admin; `scripts\` nằm ngoài thư mục web.
- Mật khẩu do script sinh và chỉ in ra màn hình, không nằm trong tham số lệnh nên không vào lịch sử lệnh. Không chuyển hướng output vào file, không chạy khi đang bật `Start-Transcript`.
- Mọi phiên cũ của tài khoản mất hiệu lực. Phải đổi mật khẩu ở lần đăng nhập đầu, trong 72 giờ.

## Email đăng nhập

- `users.email` là duy nhất (migration 003). Không có email thì lưu `NULL`; nhiều tài khoản `NULL` được phép và không đăng nhập được.
- Bỏ khoảng trắng đầu cuối; chỉ nhận ASCII in được, đúng định dạng, tối đa 100 ký tự.
- Hai địa chỉ là một nếu chỉ khác chữ hoa/thường. Chữ đã nhập được giữ nguyên.
- Áp dụng cho đăng nhập, bộ đếm thử, tạo tài khoản, import CSV, sửa manager, kích hoạt cư dân. Trang hồ sơ không cho đổi email.
- Cột giữ collation không phân biệt dấu, nên `á@…` và `a@…` cũng bị coi là trùng ở mức database. Ứng dụng từ chối ký tự ngoài ASCII nên trường hợp này không phát sinh từ giao diện.
- Trùng do hai request đồng thời bị index chặn; ứng dụng báo lỗi và rollback toàn bộ.

## Tài khoản mồ côi

Tài khoản `resident` không có hồ sơ trong `residents`, thường do hồ sơ bị xóa. Ứng dụng không tự xóa, không đổi role, không tự gắn hồ sơ. Khi đăng nhập, tài khoản này chỉ thấy thông báo cần liên hệ quản trị và trang hồ sơ của chính mình.

Phát hiện (chỉ đọc, chỉ in ID và trạng thái):

```powershell
E:\xampp\php\php.exe scripts\check-orphan-accounts.php
```

Xử lý thủ công, sau khi đã xác minh danh tính ngoài hệ thống. Cần quyền quản trị database, **sao lưu trước**:

```sql
-- Khóa tài khoản không còn dùng
UPDATE users SET reset_required = 1, auth_version = auth_version + 1 WHERE id = <user_id> AND role = 'resident';

-- Gắn vào hồ sơ đã xác minh và chưa có tài khoản
UPDATE residents SET user_id = <user_id> WHERE id = <resident_id> AND user_id IS NULL;
```

Nếu không còn hồ sơ nào, chưa có chức năng tạo hồ sơ cho tài khoản sẵn có. Chưa có giao diện quản lý hay tự động liên kết.

## 7. Phiên

- `use_strict_mode`, `use_only_cookies`, tắt `use_trans_sid`; cookie `HttpOnly`, `SameSite=Lax`, path `/Apartment`.
- `Secure` bật khi `URLROOT` là `https` hoặc request đến qua HTTPS. Môi trường test là HTTP nên không bật.
- Đổi session ID khi đăng nhập và đổi mật khẩu.
- Hết hạn sau 30 phút không hoạt động (`SESSION_IDLE_TIMEOUT`) hoặc 12 giờ kể từ đăng nhập (`SESSION_ABSOLUTE_TIMEOUT`).
- Đăng xuất: chỉ POST kèm CSRF; xóa dữ liệu, file session và cookie.
- Phiên bị loại khi: tài khoản bị xóa, `auth_version` đổi, `reset_required`, mật khẩu tạm hết hạn. `auth_version` tăng khi đổi/cấp mật khẩu và khi admin đổi email manager.

## 8. Giới hạn số lần thử

Đếm **trước** khi kiểm tra mật khẩu, khóa dòng trong transaction, lưu khóa dạng SHA-256.

| Phạm vi | Ngưỡng | Thời gian chặn |
|---|---|---|
| email + địa chỉ nguồn | 5 | 30 s, gấp đôi mỗi lần, tối đa 15 phút |
| địa chỉ nguồn | 30 | như trên |
| email từ mọi nguồn | 100 | 60 s |
| mật khẩu hiện tại (đổi mật khẩu) | 5 | như dòng đầu |

- Bộ đếm về 0 sau 1 giờ không thử; dòng quá 1 ngày bị xóa. Không khóa vĩnh viễn.
- Chỉ dùng `REMOTE_ADDR`; bỏ qua `X-Forwarded-For`.
- Đăng nhập sai luôn cùng một thông báo (HTTP 200). Bị chặn trả HTTP 429, giống nhau dù email có tồn tại hay không.
- Email phải khớp đúng chuỗi (không phân biệt hoa thường). Biến thể có dấu không vào được tài khoản.

## 9. Tính toàn vẹn danh tính

Trùng email hoặc SĐT **không** phải bằng chứng cùng một người.

- Tạo cư dân mà SĐT/email đã thuộc tài khoản hoặc hồ sơ khác: không tạo, không liên kết; ghi log ID để admin xác minh.
- SĐT thuộc một hồ sơ cư dân: hiện trang xác nhận; chỉ liên kết khi người thao tác gửi `residents/link_building` (CSRF, kiểm tra quyền và phạm vi).
- Import CSV bỏ qua và đếm các dòng trùng.
- Không tự gán manager sẵn có theo SĐT; admin dùng nút gán trong danh sách.
- Sửa email/SĐT sang giá trị của người khác bị từ chối.
- Tạo tài khoản, hồ sơ, liên kết và gán phòng nằm trong một transaction.

## 10. CSRF

Đăng nhập, đăng xuất, đổi mật khẩu và các thao tác mới (`managers/reset_password`, `residents/reset_account`, `residents/link_building`) yêu cầu token; thiếu hoặc sai trả 403. Token được thay khi đăng nhập. Đăng xuất khi phiên đã hết hạn chỉ chuyển về trang đăng nhập. Các module khác chưa được siết.

## 11. Migration, seed và rollback

Xem [database/migrations/README.md](../database/migrations/README.md).

1. Sao lưu và thử khôi phục.
2. `.\scripts\migrate-db.ps1` (chỉ chạy trên instance test; bỏ qua migration đã áp dụng; dừng ở lỗi đầu tiên).
3. `.\scripts\seed-db.ps1` nếu muốn nạp lại dữ liệu demo.

Không thu `password` về `varchar(32)` khi đã có hash mới. Rollback phá hủy dữ liệu cần được phê duyệt.

## 12. Cách kiểm thử

```powershell
.\scripts\start-db.ps1
.\scripts\start-web.ps1
.\scripts\test-authentication.ps1   # NẠP LẠI seed nhiều lần; tạo rồi xóa database tạm apartment_authtest_scratch
```

Cần `php` trong `PATH`. Kết quả ngày 2026-12-24: 220/220.

## 13. Giới hạn còn lại

- Chưa có MFA, "quên mật khẩu" tự phục vụ, hay xác minh email/SĐT.
- Danh sách mật khẩu phổ biến nhỏ, không phải kho mật khẩu bị lộ.
- Chưa có quy trình trên giao diện cho tài khoản mồ côi; xử lý bằng SQL thủ công.
- `migrate-db.ps1` chỉ hỗ trợ instance test; môi trường khác cần quy trình migrate riêng.
- Dashboard cư dân vẫn hiển thị số liệu ghi cứng (T42), không phải dữ liệu thật của cư dân.
- Bàn giao mật khẩu tạm làm thủ công; import lớn mà mất trang kết quả thì phải cấp lại từng người.
- Kẻ tấn công cùng địa chỉ nguồn có thể làm người khác bị chặn tạm thời; tấn công phân tán có thể chặn một email từng phút một.
- Sau reverse proxy, mọi người dùng chung `REMOTE_ADDR`: phải cấu hình proxy tin cậy trước khi triển khai.
- Mỗi lần kiểm tra tốn 64 MiB; nhiều request đồng thời từ nhiều nguồn có thể gây tốn bộ nhớ.
- Môi trường test không có HTTPS: chưa kiểm chứng `Secure`, HSTS trên máy chủ thật (mới kiểm tra ở mức đơn vị).
- Các form ngoài phạm vi xác thực (hồ sơ, thêm/sửa cư dân, import, xóa manager) vẫn thiếu CSRF; XSS chưa được xử lý.
- Chưa test trên trình duyệt.
