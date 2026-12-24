# Bảo mật upload file và lưu trữ ảnh

## 1. Kiến trúc

| Thành phần | Vai trò |
|---|---|
| `helpers/UploadHelper.php` | Đường duy nhất để lưu ảnh upload: kiểm tra, giải mã, mã hóa lại |
| `helpers/MediaStorage.php` | Kho ảnh riêng: đặt tên, ghi, tìm, xóa, tạo URL |
| `helpers/CsvHelper.php` | Đọc và kiểm tra file CSV (không lưu file) |
| `helpers/RequestLimit.php` | Trả 413 cho request vượt `post_max_size`, trước khi kiểm tra CSRF |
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
| Định dạng | **Chỉ JPEG và PNG** |
| Dung lượng tối đa | 5 MiB (`UploadHelper::MAX_BYTES`) |
| Cạnh tối đa | 4096 pixel |
| Tổng pixel tối đa | 8.000.000 |

Thứ tự kiểm tra: cấu trúc `$_FILES` → mã `UPLOAD_ERR` → `is_uploaded_file()` → dung lượng → tên và phần mở rộng → MIME thực tế bằng Fileinfo (không dùng MIME client gửi) → phần mở rộng khớp MIME → kích thước đọc từ header → bộ nhớ → giải mã bằng GD.

WebP, SVG, GIF, HTML, PHP, file nén, ảnh bị cắt hoặc lỗi đều bị từ chối. Toàn bộ request bị từ chối: các trường khác cũng không được lưu và ảnh cũ được giữ nguyên.

PHP cần extension `fileinfo`, `gd` (JPEG, PNG) và nên có `exif`.

**Vì sao chưa hỗ trợ WebP:** với một số file WebP hỏng, `libgd` đi kèm PHP 8.2.12 dừng request bằng fatal error không bắt được. WebP bị loại theo phần mở rộng và MIME, **trước khi gọi bộ giải mã** (quyết định của Lead Agent, PROMPT 008B). Chỉ bật lại sau khi có bộ giải mã đã được kiểm chứng.

## 3. Mã hóa lại

Ảnh được giải mã bằng GD rồi ghi thành file mới (JPEG chất lượng 85, PNG giữ kênh trong suốt, không đổi kích thước). EXIF, chú thích, nội dung nối thêm sau ảnh và tên file gốc không được giữ. Hướng xoay EXIF được áp dụng trước khi bỏ. `gd.jpeg_ignore_warning` được tắt nên JPEG hỏng bị từ chối; một số ảnh có lỗi nhỏ trong file cũng có thể bị từ chối, khi đó hãy xuất lại ảnh.

Nếu bộ giải mã vẫn gặp fatal error (ví dụ hết bộ nhớ), lúc đó chưa có gì được ghi; ứng dụng trả HTTP 422 với thông báo chung.

## 4. Kho ảnh riêng

```
<MEDIA_ROOT>\
    avatars\
    buildings\
```

- Mặc định `<project>\.local\media` (nằm ngoài web root `app\`, không vào Git).
- Đổi vị trí: chép `config\media.ini.example` thành `.local\media.ini`, đặt `root` là đường dẫn tuyệt đối.
- Ứng dụng từ chối đường dẫn tương đối, thư mục nằm trong `app\`, và thư mục con là link hoặc junction.
- Tên file là 32 ký tự hex ngẫu nhiên + `.jpg|.png`; file được tạo ở chế độ không ghi đè.
- Đọc và xóa không bao giờ tạo thư mục, không đi theo link hoặc junction ra ngoài kho.

**Quyền thư mục khi triển khai:**

- Chỉ tài khoản chạy web server (đọc, ghi, xóa) và tài khoản quản trị, sao lưu được truy cập `<MEDIA_ROOT>`. Không cấp quyền thực thi, không cấp cho `Users` hoặc `Everyone`.
- Trên Windows quyền được kế thừa từ thư mục cha: ứng dụng không tự siết ACL, người triển khai phải làm và kiểm tra bằng `icacls`.
- Kho không ghi được thì upload báo lỗi, database không đổi; chi tiết nằm trong log PHP.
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

Trang import của manager, file mẫu tải về và các form đã được kiểm tra với quy tắc này. File chỉ được đọc từ thư mục upload tạm của PHP, không chép vào đâu; PHP xóa nó khi request kết thúc.

## 9. Giới hạn request và lỗi PHP

Cấu hình của **Apache test** (`scripts\httpd-test.conf`; không sửa XAMPP):

| Thiết lập | Giá trị |
|---|---|
| `display_errors`, `display_startup_errors` | Off |
| `log_errors`, `zend.exception_ignore_args` | On |
| `upload_max_filesize` | 5M |
| `post_max_size` | 8M (đủ cho một ảnh 5 MiB cùng phần bao multipart) |
| `LimitRequestBody` | 16777216 (chặn cứng của Apache) |

Ứng dụng vẫn tự giới hạn 5 MiB cho ảnh và 1 MiB cho CSV. Request lớn hơn `post_max_size` nhận **HTTP 413**; POST chunked không có `Content-Length` nhận 411. PHP ghi một cảnh báo vào log cho mỗi request quá lớn. Đổi cấu hình thì phải `stop-web.ps1` rồi `start-web.ps1`.

**Khi triển khai thật phải đặt các thiết lập tương đương**: chúng không nằm trong mã ứng dụng. Vì lỗi không còn hiện trên trang, hãy theo dõi log PHP.

## 10. Phát hiện media mồ côi

Tiến trình có thể dừng giữa lúc lưu file và cập nhật database. Kiểm tra bằng:

```powershell
E:\xampp\php\php.exe scripts\check-media-storage.php
```

Script **chỉ đọc**: không xóa, không sửa, không tạo thư mục, không in nội dung file. Nó báo file không được tham chiếu, bản ghi trỏ tới file không tồn tại, mục lạ trong kho (chỉ đếm), và liệt kê id còn tên file kiểu cũ. Mã thoát: 0 nhất quán, 1 có phát hiện, 2 không chạy được.

Xử lý là thủ công: sao lưu trước; file không được tham chiếu chỉ xóa sau khi đã xác nhận; bản ghi thiếu file thì upload lại ảnh.

## 11. Sao lưu và khôi phục

Database và `<MEDIA_ROOT>` phải được sao lưu **cùng thời điểm** (tạm dừng upload, ví dụ dừng web server).

```powershell
$b = "<thư mục sao lưu mới, ngoài web root và ngoài Git>"
New-Item -ItemType Directory -Force $b | Out-Null
E:\xampp\mysql\bin\mysqldump.exe --defaults-file=.local\test-root.cnf --single-transaction --result-file="$b\db.sql" apartment_test
Copy-Item .local\media "$b\media" -Recurse
```

Khôi phục:

1. Nạp `db.sql` vào database (dùng `cmd /c "mysql ... < db.sql"` để dừng ở lỗi đầu tiên).
2. Chép `media` vào **một thư mục mới**, không chép đè kho đang có.
3. Đặt `.local\media.ini` trỏ tới thư mục đó.
4. Chạy `check-media-storage.php`; kết quả phải là `findings: 0` (trừ các phát hiện đã có từ lúc sao lưu).

Quy trình này được kiểm thử tự động bằng dữ liệu giả. Ảnh của luồng cũ (mục 7) không nằm trong `<MEDIA_ROOT>`, phải sao lưu riêng.

## 12. Test

```powershell
.\scripts\start-db.ps1; .\scripts\start-web.ps1
.\scripts\test-upload-security.ps1
.\scripts\test-browser-forms.ps1
```

Cần `php` trong `PATH` và không có `.local\media.ini`. Cả hai script **nạp lại seed**, sinh fixture giả lúc chạy và chỉ xóa file do chúng tạo.

- `test-upload-security.ps1`: 239 PASS, 1 BLOCKED (symbolic link: Windows không cho tài khoản này tạo), ngày 2026-12-24.
- `test-browser-forms.ps1`: Edge headless gửi các form ảnh và CSV; mọi host ngoài `127.0.0.1` bị chặn. 13/13.

Đổi kỳ vọng có chủ đích theo PROMPT 008B: các ca WebP từ "được nhận" thành "bị từ chối trước khi giải mã".

## 13. Giới hạn còn lại

- **Chưa có quét virus.** Mã hóa lại ảnh không thay cho quét mã độc; CSV cũng không được quét.
- **Chưa có giới hạn tần suất upload hay hạn mức dung lượng.**
- Hai mục trên phải được đánh giá trước khi công khai dịch vụ thật.
- Không có WebP.
- Symbolic link tới file chưa được kiểm thử (junction đã kiểm thử).
- Thiếu bộ nhớ và ghi thiếu chỉ được mô phỏng ở mức hàm; chưa thử với đĩa đầy thật.
- Cấu hình PHP ở mục 9 chỉ áp dụng cho Apache test.
- Trang `residents/import_view` của admin vốn không có form (chưa hoàn thiện từ trước); admin import từ trang gán phòng.
- Ảnh PNG động chỉ còn khung đầu.
