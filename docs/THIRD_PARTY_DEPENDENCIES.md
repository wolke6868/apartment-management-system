# Thư viện và tài nguyên bên thứ ba

Mọi script, style và font được phục vụ từ `app/public/vendor/`. File được lưu **nguyên byte** như khi tải (`.gitattributes` tắt chuyển đổi xuống dòng), nên SHA-256 kiểm tra được:

```bash
cd app/public/vendor && sha256sum <đường dẫn file>
```

Tải và kiểm tra ngày 2026-12-24.

## 1. Thư viện

| Thư viện | Phiên bản | Giấy phép | Dùng ở | Phụ thuộc |
|---|---|---|---|---|
| jQuery | 3.6.0 | MIT | trang quản lý nhân sự, thêm tòa nhà | |
| DataTables (core + style) | 1.13.4 | MIT | `managers/index`, `managers/assign`, style ở `apartments/index` | jQuery |
| SweetAlert2 | 11.26.25 | MIT | xác nhận xóa tòa nhà, thông báo | |
| Chart.js | 4.6.3 | MIT | biểu đồ admin, manager | gói sẵn `@kurkle/color` 0.6.6 (MIT) |
| Selectize | 0.15.2 | Apache-2.0 | chọn địa giới khi thêm tòa nhà | jQuery; gói sẵn Sifter, MicroPlugin (Apache-2.0) |
| Font Awesome Free | 6.4.0 | icon CC BY 4.0, font SIL OFL 1.1, mã MIT | icon toàn ứng dụng | |
| Quicksand | v37 (Google Fonts), variable 300–700 | SIL OFL 1.1 | font giao diện | |

**Đã gỡ:** axios 0.21.1. Chỉ dùng cho ba lệnh `GET` tới API địa giới và có nhiều advisory mức High; thay bằng `fetch` của trình duyệt.

**Thay đổi phiên bản so với CDN trước đây:** SweetAlert2 từ `@11` (trôi) thành 11.26.25; Chart.js từ không ghim thành 4.6.3. Các thư viện khác giữ nguyên phiên bản.

## 2. Nguồn

- Thư viện JavaScript và Font Awesome: gói chính thức trên `registry.npmjs.org` (`jquery`, `datatables.net`, `datatables.net-dt`, `sweetalert2`, `chart.js`, `@selectize/selectize`, `@fortawesome/fontawesome-free`). `sha512` của mỗi gói đã khớp `dist.integrity` do registry công bố. Chỉ chép file cần dùng; không cài package manager.
- Quicksand: `fonts.googleapis.com` / `fonts.gstatic.com/s/quicksand/v37/`; giấy phép từ `github.com/google/fonts` (`ofl/quicksand/OFL.txt`). Google không công bố checksum cho các file này. `quicksand.css` do dự án tự viết theo `unicode-range` của Google.

## 3. Lỗ hổng đã biết

Tra cứu advisory của npm (`/-/npm/v1/security/advisories/bulk`) ngày 2026-12-24 và tra lại ngày 2026-12-25: không có advisory cho các phiên bản trong bảng. SweetAlert2 11.4.9–11.22.3 bị ghi nhận có chức năng ẩn ([GHSA-qq6h-5g6j-q3cm](https://github.com/advisories/GHSA-qq6h-5g6j-q3cm), [GHSA-mrr8-v49w-3333](https://github.com/advisories/GHSA-mrr8-v49w-3333)); **không hạ xuống dải này**. Kết quả chỉ đúng tại thời điểm tra; cần tra lại trước mỗi lần phát hành.

## 4. Dịch vụ ngoài còn lại

| Dịch vụ | Dùng ở | Gửi đi | Khi không truy cập được |
|---|---|---|---|
| `provinces.open-api.vn` | thêm tòa nhà: danh sách tỉnh/huyện/xã | chỉ mã số đơn vị hành chính; không cookie, không referrer. Máy chủ dịch vụ vẫn thấy địa chỉ IP của người dùng | sau tối đa 5 giây hoặc khi lỗi, form chuyển sang nhập địa chỉ tay; cũng có nút chọn nhập tay |

Đây là **API dữ liệu trực tuyến**, không phải thư viện: local hóa JavaScript không loại bỏ phụ thuộc này. Dự án không sao chép dữ liệu của API (chưa xác minh quyền sử dụng).

Ngoài API này, ứng dụng không tải gì từ host khác.

## 5. Ảnh

`public/images/building_placeholder.png` và `public/images/avatars/default_user.png` là ảnh giữ chỗ do dự án tự vẽ bằng code (hình khối đơn giản), không lấy từ nguồn ngoài: `default_user.png` vẽ bằng GDI+ ngày 2026-12-22, `building_placeholder.png` vẽ bằng PHP GD ngày 2026-12-24 (thay cho ảnh từ dịch vụ ngoài). `public/images/default_user.png` (nguồn và giấy phép chưa rõ) không được commit và không được view nào dùng.

## 6. SHA-256

```text
aa7281a46b2bee72d57d87f710ff7d4e085b6c44681b0eb79556dd2513c96ea8  chartjs/chart.umd.min.js
41a84aa2caba645f966a18d9c2056b73e6d3a81d80bc0046bc0011a2634d4cce  chartjs/LICENSE.md
b1b66fb81a3075726e6021bda3fbd860f80294bcf9a8f7630cce6a5bdfba64f0  datatables/jquery.dataTables.min.js
c16771b87f61aa2961e85c3de6b9de027257e8d3467d927dbb23dff736a32944  datatables/jquery.dataTables.min.css
62b5fdd54371b4f6bd07a60dbc78b38814f49a8028213f540dc2733cad605382  datatables/License.txt
1edb1725a9ea8ca4dcf2f5508cee183218aa1685e47c1b23056717f754f58ebf  fontawesome/css/all.min.css
0aa8f86525273b2efa4f40f4272a188e187704252170e979dc06879adf68d43c  fontawesome/LICENSE.txt
20c4a58bc9d1d69e935d06f1528923646a715be5e218665655cade8f5f1b8c00  fontawesome/webfonts/fa-brands-400.ttf
748332090c4b8e20f95d0ff59f0be20fa9c889359d3b36d4b886d73376054207  fontawesome/webfonts/fa-brands-400.woff2
528d022dce6725f8a0811fd91d8e6513445c81ef33353a5c3234eab932551abf  fontawesome/webfonts/fa-regular-400.ttf
8e7e5ea1b15f62ab14dbd41768e8fbcd21cc859a4ea5da812457ee714299fb35  fontawesome/webfonts/fa-regular-400.woff2
67a65763c7f80903d81603bbeb9049fc2bf28508479b83ed011fe24c71fa950a  fontawesome/webfonts/fa-solid-900.ttf
7152a6933ee3d690ec2af3d09da9d701723d16aa3410a6d80f28ff8866f3b880  fontawesome/webfonts/fa-solid-900.woff2
0515a423f828ce4e6accf92a2ea0b03d19d31cc86d9af0373291e1fd4db5f348  fontawesome/webfonts/fa-v4compatibility.ttf
694a17c3d9d6c05f8aac63c544615552a4b220e9a4de863d87341a6bcfc1bc8d  fontawesome/webfonts/fa-v4compatibility.woff2
ff1523fb7389539c84c65aba19260648793bb4f5e29329d2ee8804bc37a3fe6e  jquery/jquery.min.js
d4db9ebe6f29f5168eac45ad713f055623ac5d0dcd5ba92da23d650ae012020d  jquery/LICENSE.txt
14d28541780d90f6577bb7abcc6f005bf6969614294e75c82abb8758a696ad46  quicksand/OFL.txt
b5a37861949c4489894ff1e76d3657819830e91316b40effa16c5a6923bc0928  quicksand/quicksand-latin-ext.woff2
2add7d60b1cd2ab84c9967e23d5ec08eb3fc9635c46855b17d59404dec6b410e  quicksand/quicksand-latin.woff2
602d23d1e2cb8d416e336f184720c07d06497674c2876d05821f7839bba3e6c8  quicksand/quicksand-vietnamese.woff2
1a186c93b3f1da8e63cb4adecebe5715bcb52810a0797942247dd1e505505240  quicksand/quicksand.css
319233aed8f7ff99b18282bcb3b69f6182c6d0a006d2e1637e01cd93cf4fa8f4  selectize/selectize.bootstrap4.css
5c419763078779a57ad828b7141a144bafa914c4ce11e7e0dbeb56e0361be416  selectize/selectize.min.js
f7e95a5eb74ea7434f87d7b9aacc3cbee23e03d3fc0e2129d3fad9d7405aab27  selectize/LICENSE
4e86f0e22e4771b5b8aac24c613c661806a678b1afa284d03cf6ad03d3e21a0a  sweetalert2/sweetalert2.all.min.js
879aa33feba35b3428c6485fc17cddd8c820d7a8780281aa945e60582a28c4b4  sweetalert2/LICENSE
```
