# Security review đợt tăng cường bảo mật (ngày 2026-12-24)

Tài liệu ghi lại một đợt rà soát nội bộ, trên môi trường thử nghiệm local với dữ liệu giả. **Nó không chứng minh ứng dụng an toàn** và không thay cho kiểm thử độc lập. Ứng dụng **chưa sẵn sàng cho production**.

> Đây là bản ghi tại ngày 2026-12-24. Sau đó: dashboard cư dân không còn ghi cứng ([RESIDENT_PORTAL.md](RESIDENT_PORTAL.md)), và migration 002 buộc mọi tài khoản còn hash MD5 cấp lại mật khẩu. Số liệu test trong tài liệu này là số liệu lịch sử.

## 1. Phạm vi và phương pháp

- Mã ứng dụng trong `app/`, script, cấu hình mẫu, schema, seed và lịch sử Git.
- Đọc mã (truy vấn SQL, lời gọi nguy hiểm, xử lý lỗi), test tự động qua HTTP, Edge headless chặn mọi host ngoài `127.0.0.1`, quét lịch sử Git.
- Không kiểm thử: HTTPS, reverse proxy, tải cao, đĩa đầy, bố cục giao diện, database và server đang vận hành.

## 2. Biện pháp đang có

| Nhóm | Biện pháp | Chi tiết |
|---|---|---|
| Xác thực, băm mật khẩu | Argon2id/bcrypt; hash MD5 cũ được nâng khi đăng nhập; mật khẩu tạm có hạn, buộc đổi | [AUTHENTICATION.md](AUTHENTICATION.md) |
| Phiên | ID mới khi đăng nhập; hết hạn 30 phút không hoạt động, tối đa 12 giờ; `HttpOnly`, `SameSite=Lax`, `Secure` khi HTTPS; thu hồi khi đổi mật khẩu | như trên |
| Giới hạn đăng nhập | theo cặp định danh và địa chỉ, theo địa chỉ, theo email, và khi nhập mật khẩu hiện tại | như trên |
| Phân quyền | RBAC theo vai trò; quyền theo đối tượng và tòa nhà | [AUTHORIZATION.md](AUTHORIZATION.md) |
| Toàn vẹn tài khoản | email, SĐT duy nhất; cấp và đặt lại mật khẩu có kiểm soát | [AUTHENTICATION.md](AUTHENTICATION.md) |
| Upload, ảnh, CSV | kiểm tra và mã hóa lại ảnh; kho ảnh ngoài web root, đọc qua endpoint có phân quyền; giới hạn kích thước và số dòng CSV | [UPLOAD_SECURITY.md](UPLOAD_SECURITY.md) |
| Method, CSRF, XSS, header | allowlist method; token cho mọi `POST`; escape theo ngữ cảnh; DOM an toàn; CSP một phần | [HTTP_SECURITY.md](HTTP_SECURITY.md) |
| SQL | dữ liệu client đi qua tham số PDO; phần ghép chuỗi chỉ là mệnh đề hằng; không có tham số sắp xếp từ client | mục 4 |
| Lỗi và dữ liệu nhạy cảm | `display_errors` tắt trong ứng dụng; lỗi kết nối trả thông báo chung; bí mật nằm trong `.local/` (không commit) | |
| Bên thứ ba | phục vụ từ local, ghim phiên bản, có checksum và giấy phép | [THIRD_PARTY_DEPENDENCIES.md](THIRD_PARTY_DEPENDENCIES.md) |
| File nội bộ | chỉ `app/` được Apache phục vụ; file PHP nội bộ bị chặn; Apache và MariaDB test chỉ nghe `127.0.0.1` | [AUTHORIZATION.md](AUTHORIZATION.md) |

## 3. Kết quả test

Bảng dưới là kết quả khi kết thúc đợt tăng cường bảo mật. Kết quả sau các cải tiến nghiệp vụ hóa đơn ở mục 8.

| Bộ | Pass | Fail | Blocked | Ghi chú |
|---|---|---|---|---|
| PHP lint | 92 file | 0 | | |
| `smoke-test.ps1` | 38 | 2 | 0 | T15, T42: lỗi đã biết; T15 ghi một fatal vào log |
| `test-authentication.ps1` | 220 | 0 | | |
| `test-authorization.ps1` | 412 | 0 | | |
| `test-authorization-positive.ps1` | 81 | 0 | | |
| `test-internal-access.ps1` | 124 | 0 | | |
| `verify-sanitization.ps1` | 0 check fail | 0 | | |
| `test-upload-security.ps1` | 239 | 0 | 1 | symbolic link; xem ghi chú dưới. Log có 3 cảnh báo dự kiến từ ca vượt giới hạn |
| `test-browser-forms.ps1` | 13 | 0 | 0 | |
| `test-csrf.ps1` | 549 | 0 | | |
| `test-xss.ps1` | 53 | 0 | | |
| `test-sql-input.ps1` | 23 | 0 | | mới |
| `test-browser-security.ps1` | 70 | 0 | 2 | xem dưới |
| `check-media-storage.php` | 0 phát hiện | | | |

Ngoài các dòng nêu trên, PHP error log không có cảnh báo hay lỗi mới. Test trình duyệt không ghi nhận lỗi JavaScript, lỗi console, vi phạm CSP hay tài nguyên local tải hỏng.

**Ca chập chờn:** `a chunked POST without a length gives 411` fail một lần (nhận 403, request vẫn bị từ chối) trong ba lần chạy bộ upload; hai lần chạy lại và mười lần gửi riêng đều trả 411. Chưa xác định nguyên nhân. Test không bị sửa.

**Blocked:** (1) chọn tỉnh/huyện/xã với API thật, vì API ở bên ngoài (mã trang được kiểm tra với phản hồi giả lập); (2) nút gỡ quản lý, do lỗi có sẵn.

## 4. Phát hiện

Không phát hiện lỗi mức Critical trong phạm vi đã rà.

### Đã khắc phục trong đợt tăng cường bảo mật

- Phân quyền theo vai trò và đối tượng; xác thực và phiên; upload và ảnh riêng tư; CSRF; ghi dữ liệu bằng `GET`; XSS đã biết. Chi tiết ở các tài liệu ở mục 2.

### Đã khắc phục trong đợt rà soát này

| Mức | Phát hiện |
|---|---|
| Medium | Script tải từ CDN, có thư viện không ghim phiên bản, không kiểm tra toàn vẹn |
| Medium | Thư viện HTTP phía client bản cũ có advisory mức High (đã gỡ) |
| Low | Một trang khác có thể làm người dùng bị đăng xuất |
| Low | Việc ẩn lỗi PHP phụ thuộc hoàn toàn vào cấu hình server |

### Chưa khắc phục

| Mức | Phát hiện |
|---|---|
| Medium | CSP còn cho phép mã inline |
| Medium | Chưa quét virus; chưa giới hạn tần suất và dung lượng upload |
| Low | CCCD chỉ kiểm tra 6–20 ký tự chữ và số, chưa theo định dạng 9/12 chữ số |
| Low | Hash MD5 cũ vẫn được chấp nhận cho tới khi tài khoản đăng nhập |
| Limitation | Dashboard cư dân dùng số ghi cứng (T42) |
| Limitation | Chưa có MFA; chưa kiểm chứng HTTPS; file tĩnh không có security header; sau reverse proxy giới hạn đăng nhập dùng chung địa chỉ |

## 5. Giới hạn của môi trường thử nghiệm

- Windows, Apache và MariaDB riêng cho test, HTTP trên loopback, dữ liệu giả.
- Schema lấy từ dump cũ, chưa đối chiếu với database đang vận hành.
- Advisory của thư viện chỉ đúng tại ngày tra cứu.

## 6. Yêu cầu khi triển khai thực tế

1. Web root chỉ là `app/`. Không đặt cả repository dưới web root: `.local/`, `database/`, `config/`, `docs/` phải ở ngoài.
2. HTTPS, cookie `Secure`, HSTS; đặt đúng `URLROOT`.
3. Cấu hình PHP tương đương `scripts/templates/httpd.conf.template` (giới hạn upload, log lỗi, không hiển thị lỗi); theo dõi log.
4. Nếu có reverse proxy: cấu hình proxy tin cậy trước khi dùng giới hạn đăng nhập.
5. Mật khẩu database riêng, quyền tối thiểu; kế hoạch sao lưu database và kho ảnh cùng thời điểm.
6. Migration database theo [AUTHENTICATION.md](AUTHENTICATION.md), sau khi đối chiếu schema thật.

## 7. Danh mục kiểm tra trước khi công khai mã nguồn

1. Lỗi toàn vẹn hóa đơn đã sửa và có test ([BILLING_LOGIC.md](BILLING_LOGIC.md)).
2. Quét lại bí mật và dữ liệu cá nhân trên toàn bộ lịch sử. Lần quét ngày 2026-12-24 không tìm thấy bí mật cục bộ nào trong lịch sử; không cần viết lại lịch sử.
3. Quyết định về giấy phép (hiện không cấp giấy phép mã nguồn mở, xem README) và giữ nguyên thông báo bản quyền bên thứ ba.
4. Tra lại advisory của thư viện.
5. README nói rõ đây là bản demo portfolio, không dùng cho production.

## 8. Sau các cải tiến nghiệp vụ hóa đơn (2026-12-24)

| Bộ | Pass | Fail | Blocked |
|---|---|---|---|
| `smoke-test.ps1` | 39 | 1 (T42) | 0 |
| `test-authentication.ps1` | 220 | 0 | |
| `test-authorization.ps1` | 413 | 0 | |
| `test-authorization-positive.ps1` | 81 | 0 | |
| `test-internal-access.ps1` | 129 | 0 | |
| `test-upload-security.ps1` | 239 | 0 | 1 |
| `test-csrf.ps1` | 549 | 0 | |
| `test-xss.ps1` | 53 | 0 | |
| `test-sql-input.ps1` | 23 | 0 | |
| `test-browser-forms.ps1` | 13 | 0 | |
| `test-browser-security.ps1` | 78 | 0 | 1 (API địa chỉ bên ngoài) |
| `test-billing.ps1` (mới) | 125 | 0 | |
| `test-business-logic.ps1` (mới) | 54 | 0 | |

Các bổ sung tiếp theo cho nghiệp vụ hóa đơn được mô tả trong [BILLING_LOGIC.md](BILLING_LOGIC.md).

Một số ca cũ dựa trên hành vi đã đổi nên được sửa: đơn giá nước theo tòa, khóa kỳ đã thu, không gán vào phòng bảo trì, số tiền do server tính.
