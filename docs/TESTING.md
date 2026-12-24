# Kiểm thử

Test chạy trên instance cục bộ của bản clone ([LOCAL_DEVELOPMENT.md](LOCAL_DEVELOPMENT.md)); khởi động trước bằng `.\scripts\start-local.ps1`.

```powershell
.\scripts\test-all.ps1 -Quick   # lint PHP + smoke test, không đổi dữ liệu nghiệp vụ
.\scripts\test-all.ps1          # toàn bộ
```

**Toàn bộ regression thay mọi dòng trong database demo.** Nó từ chối chạy nếu server không phải instance của project, hoặc nếu có tài khoản không thuộc `@example.test`. Đừng chạy trong lúc đang dùng ứng dụng.

Trước khi chạy, `test-all.ps1` kiểm tra: script có chữ ngoài ASCII phải có UTF-8 BOM, đúng database, web đang chạy. Sau đó chạy từng bộ trong một tiến trình riêng và tổng hợp số Pass, Fail, Blocked, thời gian, mã thoát.

| Mã thoát | Nghĩa |
|---|---|
| 0 | không có case nào Fail (case Blocked được liệt kê riêng, không tính là Pass) |
| 1 | có case hoặc bộ test Fail, hoặc bộ test không chạy hết |
| 2 | kiểm tra trước khi chạy không đạt |

Log từng bộ và `summary.csv`: `.runtime\logs\test-all\`.

| Bộ | Nội dung | Tài liệu |
|---|---|---|
| `smoke-test` | đăng nhập và trang chính của ba vai trò | |
| `test-authentication` | mật khẩu, phiên, khóa đăng nhập | [AUTHENTICATION.md](AUTHENTICATION.md) |
| `test-authorization`, `-positive`, `test-internal-access` | phân quyền, phạm vi tòa nhà, file nội bộ | [AUTHORIZATION.md](AUTHORIZATION.md) |
| `test-upload-security` | upload, ảnh riêng tư, CSV | [UPLOAD_SECURITY.md](UPLOAD_SECURITY.md) |
| `test-csrf`, `test-xss`, `test-sql-input` | method, CSRF, XSS, header | [HTTP_SECURITY.md](HTTP_SECURITY.md) |
| `test-billing`, `test-business-logic` | tính phí, phát hành, thu, quy tắc cư dân | [BILLING_LOGIC.md](BILLING_LOGIC.md) |
| `test-resident-portal` | cổng cư dân, chủ sở hữu hóa đơn | [RESIDENT_PORTAL.md](RESIDENT_PORTAL.md) |
| `verify-sanitization` | không lộ ngân hàng, mật khẩu, hash; lỗi cấu hình | |
| `test-browser-*` | hành vi trên Edge headless, chỉ `127.0.0.1` | |

Mỗi bộ cũng chạy riêng được, ví dụ `.\scripts\test-billing.ps1`.

## Case Blocked đã biết

| Case | Lý do |
|---|---|
| upload security: symlink | tài khoản Windows thường không tạo được symlink |
| browser security: chọn tỉnh/huyện/xã | cần API bên ngoài; trình duyệt test chặn mọi host ngoài |

## Giới hạn

Test trình duyệt kiểm tra hành vi (JavaScript, form, upload, CSV) và không có request ra ngoài; không so sánh bố cục. Môi trường là HTTP trên máy cục bộ, nên cờ `Secure` của cookie và HSTS không được kiểm thử.
