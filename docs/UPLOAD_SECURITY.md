# Bảo mật upload file và lưu trữ ảnh

## 1. Kiến trúc

| Thành phần | Vai trò |
|---|---|
| `helpers/UploadHelper.php` | Đường duy nhất để lưu ảnh upload: kiểm tra, giải mã, mã hóa lại |
| `helpers/MediaStorage.php` | Kho ảnh riêng: đặt tên, ghi, tìm, xóa, tạo URL |
| `helpers/CsvHelper.php` | Đọc và kiểm tra file CSV (không lưu file) |
| `controllers/MediaControllers.php` | Đường duy nhất để đọc ảnh đã lưu |
| `models/MediaModels.php` | Khóa dòng khi thay ảnh, kiểm tra còn tham chiếu, quan hệ cư dân–tòa nhà |

Cột `users.avatar` và `buildings.image` chỉ chứa **tên file**. Không đổi schema.

| Luồng upload | Ai được dùng | Kết quả |
|---|---|---|
| `POST /users/profile` (`avatar`) | Người đăng nhập, chỉ tài khoản của mình | avatar |
| `POST /managers/update/{id}` (`avatar`) | Admin, đối tượng là manager | avatar |
| `POST /buildings/edit/{id}` (`image`) | Admin | ảnh tòa nhà |
| `POST /managers/import[/{building}]` (`file_csv`) | Admin | tài khoản manager |
| `POST /residents/import` (`file_excel`, `file_csv`) | Admin; manager trong tòa được giao | cư dân |

Mọi action trên yêu cầu đăng nhập, đúng vai trò, đúng phạm vi đối tượng và CSRF token. Form thêm tòa nhà không có ô ảnh: ảnh đầu tiên được thêm qua trang sửa.

## 2. Ảnh được chấp nhận

| Quy tắc | Giá trị |
|---|---|
| Định dạng | JPEG, PNG, WebP tĩnh |
| Dung lượng tối đa | 5 MiB (`UploadHelper::MAX_BYTES`) |
| Cạnh tối đa | 4096 pixel |
| Tổng pixel tối đa | 8.000.000 |

Thứ tự kiểm tra: cấu trúc `$_FILES` → mã `UPLOAD_ERR` → `is_uploaded_file()` → dung lượng → tên và phần mở rộng → MIME thực tế bằng Fileinfo (không dùng MIME client gửi) → phần mở rộng khớp MIME → kích thước đọc từ header → cấu trúc RIFF (WebP) → bộ nhớ → giải mã bằng GD.

SVG, GIF, HTML, PHP, file nén, ảnh bị cắt hoặc lỗi đều bị từ chối. Toàn bộ request bị từ chối: các trường khác cũng không được lưu và ảnh cũ được giữ nguyên.

PHP cần extension `fileinfo`, `gd` (JPEG, PNG, WebP) và nên có `exif`.

## 3. Mã hóa lại

Ảnh được giải mã bằng GD rồi ghi thành file mới (JPEG và WebP chất lượng 85, PNG giữ kênh trong suốt, không đổi kích thước). EXIF, chú thích, nội dung nối thêm sau ảnh và tên file gốc không được giữ. Hướng xoay EXIF được áp dụng trước khi bỏ. `gd.jpeg_ignore_warning` được tắt nên JPEG hỏng bị từ chối; một số ảnh có lỗi nhỏ trong file cũng có thể bị từ chối, khi đó hãy xuất lại ảnh.

`libgd` kết thúc request bằng **fatal error** với một số WebP có khung đúng nhưng dữ liệu hỏng. Lúc đó chưa có gì được ghi; ứng dụng trả HTTP 422 với thông báo chung thay vì trang lỗi có đường dẫn. Log PHP vẫn ghi lỗi này.

## 4. Kho ảnh riêng

```
<MEDIA_ROOT>\
    avatars\
    buildings\
```

- Mặc định `<project>\.local\media` (nằm ngoài web root `app\`, không vào Git).
- Đổi vị trí: chép `config\media.ini.example` thành `.local\media.ini`, đặt `root` là đường dẫn tuyệt đối.
- Ứng dụng từ chối đường dẫn tương đối, thư mục nằm trong `app\`, và thư mục con là link hoặc junction.
- Tên file là 32 ký tự hex ngẫu nhiên + `.jpg|.png|.webp`; file được tạo ở chế độ không ghi đè.
- Tài khoản chạy web server cần quyền đọc và ghi thư mục này, không cần quyền thực thi. Trên Windows quyền kế thừa từ thư mục cha; khi triển khai thật phải tự siết ACL.
- Không tạo Alias hay rewrite tới thư mục này.

## 5. Đọc ảnh

`GET /media/avatar/{userId}`, `GET /media/building/{buildingId}`. Client chọn đối tượng, không chọn file.

| Ảnh | Admin | Manager | Resident | Guest |
|---|---|---|---|---|
| Avatar | mọi tài khoản | chỉ của mình | chỉ của mình | không |
| Tòa nhà | mọi tòa | tòa được giao | tòa của hồ sơ mình (`resident_building`) | không |

Guest được chuyển tới trang đăng nhập. Không có quyền: 403. Không có đối tượng, không có ảnh, hoặc tên trong database không do kho mới tạo: 404. Phản hồi có `Content-Type` đúng loại, `X-Content-Type-Options: nosniff`, `Content-Security-Policy: default-src 'none'`, `Cache-Control: private, no-store`. Người đang bị buộc đổi mật khẩu không truy cập được.

Khi không có ảnh hợp lệ, giao diện dùng placeholder của ứng dụng.

## 6. Thay và xóa ảnh

1. Kiểm tra quyền, CSRF và các trường khác.
2. Lưu file mới.
3. Trong một transaction: khóa dòng, đọc tên ảnh cũ, cập nhật.
4. Lỗi ở bước 3: xóa file mới, giữ ảnh cũ.
5. Thành công: xóa file cũ nếu nó thuộc kho mới và không còn dòng nào tham chiếu.

Xóa tòa nhà hoặc manager cũng xóa ảnh do kho quản lý của đối tượng đó. File của luồng cũ không bao giờ bị ứng dụng xóa.

Nếu tiến trình bị dừng giữa bước 2 và 3, có thể còn một file không được tham chiếu. File đó không truy cập được qua HTTP; hiện chưa có công cụ dọn.

## 7. Ảnh của luồng cũ

Thư mục `app\images\`, `app\public\uploads\`, `app\public\images\avatars\` được giữ nguyên, không xóa, không chuyển. Mỗi thư mục có `.htaccess` từ chối mọi truy cập (riêng `avatars` chỉ cho `default_user.png`). Cần Apache `AllowOverride AuthConfig` hoặc `All`. Web server khác Apache phải cấu hình tương đương.

Database có thể còn tên file cũ; giao diện hiển thị placeholder.

Chuyển đổi trong tương lai (cần phê duyệt riêng):

1. Sao lưu database và ba thư mục cũ.
2. Người vận hành xác nhận từng ảnh đúng chủ sở hữu.
3. Cách an toàn đã có: chủ tài khoản hoặc admin upload lại qua giao diện.
4. Nếu chuyển hàng loạt: viết script CLI dùng cùng quy tắc kiểm tra và mã hóa lại, ghi vào kho mới rồi cập nhật tên trong database; không chép file nguyên bản.

## 8. CSV

| Quy tắc | Giá trị |
|---|---|
| Dung lượng tối đa | 1 MiB |
| Số dòng dữ liệu tối đa | 200 (vượt: từ chối cả file) |
| Bảng mã | UTF-8, có hoặc không BOM |
| Dấu phân cách | `,` hoặc `;` (theo dòng tiêu đề) |

Cột manager: `Tên; SĐT; Email`. Cột cư dân: `Họ và Tên, Số điện thoại, CCCD/CMND, Email, Ngày sinh, Giới tính` (bốn cột đầu bắt buộc). Tiêu đề tiếng Việt hoặc tiếng Anh (`name, phone, idcard, email, dob, gender`), đúng thứ tự.

Kiểm tra từng dòng: tên 1–100 ký tự, không có `<`, `>` và không bắt đầu bằng `= + - @`; SĐT chỉ gồm số và dấu phân cách (tự bù số 0 đầu); ngày `YYYY-MM-DD` hoặc để trống; giới tính `Nam`, `Nữ` hoặc để trống; không có ô thừa. Dòng lỗi bị bỏ qua và được đếm trong thông báo. Quy tắc email, trùng danh tính và transaction theo từng dòng giữ nguyên (xem [AUTHENTICATION.md](AUTHENTICATION.md)).

File chỉ được đọc từ thư mục upload tạm của PHP, không chép vào đâu; PHP xóa nó khi request kết thúc.

## 9. Sao lưu

Sao lưu database và `<MEDIA_ROOT>` cùng thời điểm, khôi phục cả hai cùng nhau. Git không chứa ảnh. Quy trình này chưa được diễn tập.

## 10. Test

```powershell
.\scripts\start-db.ps1; .\scripts\start-web.ps1
.\scripts\test-upload-security.ps1
```

Cần `php` trong `PATH` và không có `.local\media.ini`. Script **nạp lại seed**, sinh fixture giả lúc chạy, và chỉ xóa file do nó tạo. Kết quả: `.runtime\logs\upload-security-results.csv`. Ngày 2026-12-24: 181/181.

## 11. Giới hạn còn lại

- Chưa test trên trình duyệt.
- Trang `residents/import_view` của admin vốn không có form (chưa hoàn thiện từ trước); admin import từ trang gán phòng.
- Không quét virus.
- `display_errors` của XAMPP đang bật: lỗi PHP không bắt ở các chức năng khác vẫn có thể hiện đường dẫn. Cần tắt khi triển khai thật.
- `post_max_size` và `upload_max_filesize` của PHP là 40 MB; giới hạn 5 MiB do ứng dụng áp dụng sau khi nhận file. Nên hạ ở cấu hình web server.
- Không có giới hạn tần suất upload hay hạn mức dung lượng theo người dùng.
- Ảnh WebP động không được hỗ trợ; ảnh PNG động chỉ còn khung đầu.
