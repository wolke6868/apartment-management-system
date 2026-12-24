# Xác thực và bảo mật phiên

Phân quyền (vai trò, phạm vi tòa nhà) xem [AUTHORIZATION.md](AUTHORIZATION.md).

## 1. Kiến trúc

| Thành phần | Trách nhiệm |
|---|---|
| `helpers/PasswordHelper.php` | Nơi duy nhất băm, kiểm tra, sinh và đánh giá mật khẩu |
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
| Bất kỳ | cư dân không có email | Không đăng nhập được cho đến khi admin cấp (dùng email của hồ sơ) |

Mật khẩu tạm:

- Chỉ hiển thị **một lần**, ngay trong phản hồi POST cho admin (`Cache-Control: no-store`). Không lưu bản rõ, không vào session, URL, log.
- Hết hạn sau 72 giờ (`TEMP_PASSWORD_HOURS`), phải đổi ở lần đăng nhập đầu.
- Mất hoặc lỡ tải lại trang thì không xem lại được: cấp mật khẩu mới cho từng tài khoản (nút trong trang sửa manager / sửa cư dân).

Admin chuyển mật khẩu cho người dùng bằng kênh riêng, ngoài ứng dụng. Ứng dụng không gửi email/SMS.

## 5. Đổi mật khẩu bắt buộc

Khi `must_change_password = 1`, router chỉ cho `users/change_password` và `users/logout`. Trang khác trả 302 về trang đổi mật khẩu; AJAX/JSON trả 403.

Đổi thành công: lưu hash mới, đặt `password_changed_at`, xóa cờ và hạn, tăng `auth_version` (mọi phiên khác mất hiệu lực), cấp session ID mới. User bị đổi luôn là user của phiên; ID gửi từ trình duyệt bị bỏ qua.

## 6. Dữ liệu cũ và tài khoản hỏng

| Giá trị đang lưu | Xử lý |
|---|---|
| Argon2 / bcrypt đầy đủ | Dùng bình thường; băm lại nếu tham số cũ |
| MD5 + salt, **admin** | Đăng nhập được một lần theo cách cũ, nâng lên Argon2id, xóa salt, buộc đổi mật khẩu |
| MD5 + salt, **manager / cư dân** | Migration đặt `reset_required`; admin cấp mật khẩu mới |
| Bcrypt bị cắt, chuỗi sai định dạng | `reset_required`; không bao giờ so sánh được |

Lý do reset toàn bộ manager/cư dân dùng MD5: ứng dụng chỉ tạo MD5 cho họ bằng mật khẩu mặc định dùng chung, còn mật khẩu tự đổi bị lưu thành bcrypt cắt cụt. Không phân biệt an toàn được nên chọn reset. Đánh đổi: họ không đăng nhập được cho đến khi admin cấp mật khẩu.

Nếu không còn admin nào đăng nhập được (chỉ chạy được trên máy chủ, bằng dòng lệnh):

```powershell
E:\xampp\php\php.exe scripts\reset-password.php <email admin>
```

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

## 11. Migration và rollback

Xem [database/migrations/README.md](../database/migrations/README.md).

1. Sao lưu và thử khôi phục.
2. `.\scripts\migrate-db.ps1` (chỉ chạy trên instance test; không chạy lại nếu đã áp dụng).

Không thu `password` về `varchar(32)` khi đã có hash mới. Rollback phá hủy dữ liệu cần được phê duyệt.

## 12. Cách kiểm thử

```powershell
.\scripts\start-db.ps1
.\scripts\start-web.ps1
.\scripts\test-authentication.ps1   # NẠP LẠI seed trước và sau; tạo rồi xóa database tạm apartment_authtest_scratch
```

Cần `php` trong `PATH`. Kết quả ngày 2026-12-24: 142/142.

## 13. Giới hạn còn lại

- Chưa có MFA, "quên mật khẩu" tự phục vụ, hay xác minh email/SĐT.
- Danh sách mật khẩu phổ biến nhỏ, không phải kho mật khẩu bị lộ.
- `users.email` chưa có chỉ mục duy nhất; email trùng từ dữ liệu cũ thì không tài khoản nào đăng nhập được.
- Bàn giao mật khẩu tạm làm thủ công; import lớn mà mất trang kết quả thì phải cấp lại từng người.
- Kẻ tấn công cùng địa chỉ nguồn có thể làm người khác bị chặn tạm thời; tấn công phân tán có thể chặn một email từng phút một.
- Sau reverse proxy, mọi người dùng chung `REMOTE_ADDR`: phải cấu hình proxy tin cậy trước khi triển khai.
- Mỗi lần kiểm tra tốn 64 MiB; nhiều request đồng thời từ nhiều nguồn có thể gây tốn bộ nhớ.
- Môi trường test không có HTTPS: chưa kiểm chứng `Secure`, HSTS trên máy chủ thật (mới kiểm tra ở mức đơn vị).
- Các form ngoài phạm vi xác thực (hồ sơ, thêm/sửa cư dân, import, xóa manager) vẫn thiếu CSRF; XSS chưa được xử lý.
- Chưa test trên trình duyệt.
