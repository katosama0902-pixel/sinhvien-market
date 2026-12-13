# Hướng dẫn cài đặt và chạy SinhVienMarket (local)

Hệ thống gồm 3 phần chạy độc lập:

| Phần | Công nghệ | Địa chỉ mặc định |
|---|---|---|
| Cơ sở dữ liệu | MySQL 8 / MariaDB 10.4+ (ví dụ MariaDB của XAMPP) | `127.0.0.1:3306` |
| API | PHP 8.3, front controller `index.php` | `http://localhost:8081` |
| Giao diện | Next.js 16 (thư mục `sinhvien-market-next/frontend`) | `http://localhost:3000` |

Next.js chuyển mọi request `/api/*` và `/auth/google*` sang PHP, nên người dùng chỉ mở cổng 3000.
Có Docker thì xem thêm [`DEMO_DOCKER.md`](./DEMO_DOCKER.md).

## 1. Yêu cầu

- PHP **8.3** CLI, bật các extension `pdo_mysql`, `curl`, `mbstring`, `openssl`, `fileinfo`.
  `php.ini` phải trỏ tới một bộ chứng chỉ CA. Nếu thiếu, đăng nhập Google và Gemini sẽ báo **cURL error 60**:
  ```ini
  curl.cainfo = "C:/php/extras/ssl/cacert.pem"
  openssl.cafile = "C:/php/extras/ssl/cacert.pem"
  ```
  (Có thể chép file `ca-bundle.crt` của Git for Windows hoặc `curl-ca-bundle.crt` của XAMPP.)
- MySQL 8 hoặc MariaDB 10.4+.
- Node.js **20+** và npm.

## 2. Cơ sở dữ liệu

```powershell
mysql -u root -e "CREATE DATABASE sinhvien_market CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
Get-Content .\database\schema.sql -Raw | mysql -u root sinhvien_market   # chỉ cho DB mới: file này xóa và tạo lại toàn bộ bảng
php scripts/migrate.php                                                   # chạy các migration còn thiếu (an toàn khi chạy lại)
```

`schema.sql` tạo 3 tài khoản mẫu (mật khẩu `Admin@123`, **đổi ngay sau khi cài**):

| Vai trò | Email |
|---|---|
| Admin (đăng nhập ở `/admin-login`) | `admin@sinhvienmarket.example` |
| Sinh viên (có tích xanh) | `sinhvien.a@hutech.example.edu` |
| Sinh viên | `sinhvien.b@example.com` |

Các email này thuộc tên miền dành riêng cho thử nghiệm, nên không trùng người thật và không nhận được thư.

## 3. Cấu hình API (PHP)

```powershell
Copy-Item .env.example .env
```

Các khóa quan trọng trong `.env`:

| Khóa | Giá trị khi chạy local |
|---|---|
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` | Thông tin DB ở bước 2 |
| `APP_URL` | `http://localhost:8081` |
| `NEXT_APP_URL` | `http://localhost:3000`. **Bắt buộc**: các trang PHP cũ chuyển hướng sang đây |
| `GEMINI_API_KEY` | Key Google AI Studio: tìm kiếm AI, bot trả lời tin nhắn, kiểm duyệt bài |
| `GEMINI_CHAT_MODEL` | *(tùy chọn)* Danh sách model chat thử lần lượt, mặc định `gemini-3.1-flash-lite,gemini-3.5-flash-lite` |
| `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` | OAuth client loại *Web application* |
| `GOOGLE_REDIRECT_URI` | `http://localhost:3000/auth/google/callback` (đi qua Next.js, Next chuyển tiếp sang API). Phải khai báo **y hệt** trong Google Cloud Console |
| `MAIL_HOST`, `MAIL_PORT`, `MAIL_USER`, `MAIL_PASS` | *(tùy chọn)* Gửi mã OTP và link đặt lại mật khẩu qua Gmail: `smtp.gmail.com`, `587`, địa chỉ Gmail và **App Password** 16 ký tự (Google Account → Security → 2-Step Verification → App passwords), không phải mật khẩu Gmail. Để trống thì khi `APP_ENV` là `local`/`development`/`demo`, nội dung thư (kèm mã OTP) được ghi vào `storage/logs/mock_mail.log`; ở `production` API báo lỗi "không gửi được mã" |
| `STUDENT_EMAIL_DOMAINS` | *(tùy chọn)* Đuôi email trường được cấp tích xanh, ngoài `.edu.vn`, `.ac.vn`, `.edu` |
| `PUSHER_APP_ID`, `PUSHER_APP_KEY`, `PUSHER_APP_SECRET`, `PUSHER_APP_CLUSTER` | *(tùy chọn)* Chat tức thời. Tạo app *Channels* miễn phí tại dashboard.pusher.com, chép 4 giá trị ở tab *App Keys*. Không có thì chat tự cập nhật mỗi 5 giây |

Không commit file `.env`.

Khởi động API:

```powershell
php -S 127.0.0.1:8081 index.php
```

## 4. Giao diện (Next.js)

```powershell
cd sinhvien-market-next/frontend
npm ci
Copy-Item .env.example .env.local
```

Trong `.env.local`:

```env
NEXT_PUBLIC_USE_MOCK=false
NEXT_PUBLIC_API_URL=/api
PHP_BACKEND_URL=http://127.0.0.1:8081
```

```powershell
npm run dev            # phát triển, http://localhost:3000
# hoặc bản chạy demo:
npm run build; npm run start
```

Luôn mở bằng **`localhost`**, đừng dùng `127.0.0.1`: cookie đăng nhập Google gắn với `localhost`.

`NEXT_PUBLIC_USE_MOCK=true` chạy giao diện với dữ liệu giả, không cần PHP. Chế độ này không có tìm kiếm AI thật.

## 5. Dữ liệu demo (tùy chọn)

Chỉ chạy trên DB dành cho demo hoặc thử nghiệm:

```powershell
# 19 nội quy KTX, mỗi mục ghi căn cứ (Thông tư 27/2011/TT-BGDĐT, Luật Cư trú, luật thuốc lá,
# rượu bia, PCCC 2024…; giờ giấc theo mô hình KTX ĐHQG-HCM). Trợ lý nội quy trả lời từ đây.
# Chạy lại được: mục cùng tiêu đề được cập nhật nội dung, mục còn thiếu được thêm.
Get-Content .\database\demo\dorm-rules.sql -Raw | mysql -u root sinhvien_market

# Sự kiện đặc biệt mẫu "School Fest" kèm ảnh banner quảng bá (dải đầu trang, slide trang chủ,
# trang Thông báo), ngày tính từ hôm chạy. Cần migration 20261213_featured_events và
# 20261214_event_banners (php scripts/migrate.php). Cán bộ KTX đổi/gỡ ảnh ở /admin/residence/notices.
Get-Content .\database\demo\featured-event.sql -Raw | mysql -u root sinhvien_market

# 20 tài khoản sinh viên test + 124 sản phẩm, sản phẩm nào cũng có ảnh. Từ chối chạy ở production
# hoặc khi chạy lần 2.
$env:TEST_ACCOUNTS_PASSWORD = "<mật khẩu chung tự đặt>"
php scripts/seed-test-marketplace.php --database=sinhvien_market --confirm=sinhvien_market

# Cập nhật DB đã seed từ trước: gắn ảnh cho tin còn thiếu ảnh, thêm các tin mới trong listings.json,
# gắn ảnh cho 3 sản phẩm mẫu của schema.sql. Chạy lại không thay đổi gì thêm.
# Nguồn ảnh (Wikimedia Commons, giấy phép tự do) hoặc ảnh tự vẽ: database/demo/test-marketplace/ATTRIBUTION.json
php scripts/sync-test-marketplace.php --database=sinhvien_market --confirm=sinhvien_market

# Dữ liệu vận hành KTX cho demo: tài khoản quanly.ktx / kythuat.ktx, 12 hóa đơn, 6 phiếu sửa chữa,
# 3 ki-ốt, giường trống, hồ sơ chờ duyệt, thông báo. Chạy sau lệnh trên (cùng mật khẩu chung).
php scripts/seed-demo-ktx.php --database=sinhvien_market --confirm=sinhvien_market

# Tọa độ 2 tòa KTX + 5 điểm hẹn an toàn (tọa độ minh họa; sửa lại ở /admin/residence/meeting-points).
# Cần đã chạy scripts/migrate.php (migration 20261203_campus_meeting_points.sql).
Get-Content .\database\demo\meeting-points.sql -Raw | mysql -u root sinhvien_market

# Tạo vector Gemini cho mọi sản phẩm đang bán (cần GEMINI_API_KEY).
# Chạy lại sau sync-test-marketplace.php: ảnh/tin mới chưa có vector thì tìm kiếm AI chỉ
# kịp phân tích một phần và kiểm tra "ảnh trùng tin người khác" không so được với các ảnh đó.
php scripts/index-marketplace-embeddings.php
```

Admin cũng tạo được vector trên giao diện: *So sánh mô hình AI → Cập nhật vector sản phẩm*.
Tin mới được tạo vector ngay khi được duyệt. Một lượt tìm kiếm chỉ dùng tối đa 18 giây cho Gemini
(`SmartSearchService::GEMINI_BUDGET_SECONDS`); quá thời gian đó thì trả kết quả đang có
(hoặc chuyển sang tìm theo từ khóa) thay vì lỗi 500.

**Bản đồ "Gần tôi"** (`/nearby`) dùng Leaflet + nền bản đồ OpenStreetMap: không cần khóa API nhưng máy
phải có Internet để tải ô bản đồ (nếu không, trang vẫn hiện danh sách món và báo không tải được bản đồ).
Tọa độ tòa KTX và điểm hẹn lấy từ `meeting-points.sql` ở trên.

## 5b. Ứng dụng Android (Flutter)

Thư mục [`mobile/`](../../mobile/README.md): app dùng chung tài khoản và API với website (gọi qua địa chỉ
website, mặc định `http://10.0.2.2:3000` cho máy ảo Android). Cách chạy, build APK, đổi địa chỉ máy chủ và
deep link `svmarket://app/product/<id>`: xem `mobile/README.md`. Chép APK vào
`sinhvien-market-next/frontend/public/downloads/sinhvienmarket.apk` để trang `/app` của website cho tải.

## 6. Kiểm thử

```powershell
vendor/bin/phpunit                                    # PHP (cần DB ở bước 2 đang chạy)
cd sinhvien-market-next/frontend
npx vitest run; npx eslint .; npx tsc --noEmit         # tsc cần chạy `npm run build` hoặc `dev` một lần trước để sinh kiểu route
```

Smoke test với dữ liệu thật: xem [`scripts/qa/README.md`](../../scripts/qa/README.md).
Kiểm thử toàn hệ thống (260 kiểm tra API + 25 kịch bản trình duyệt): xem [`BAO_CAO_KIEM_THU_W10.md`](../bao-cao-ky-thuat/BAO_CAO_KIEM_THU_W10.md) mục 8.
Kịch bản demo bảo vệ: [`KICH_BAN_DEMO.md`](./KICH_BAN_DEMO.md).
Benchmark AI: xem [`database/demo/marketplace/README.md`](../../database/demo/marketplace/README.md) và `scripts/eval/`.

## 7. Lỗi thường gặp

| Hiện tượng | Nguyên nhân / cách xử lý |
|---|---|
| Đăng nhập Google báo "Máy chủ không xác thực được với Google"; log có `cURL 60` | `php.ini` thiếu `curl.cainfo` (xem bước 1) |
| Đăng ký xong không nhận được email OTP | Chưa cấu hình `MAIL_USER`/`MAIL_PASS`: mở `storage/logs/mock_mail.log` lấy mã, hoặc điền App Password Gmail vào `.env` rồi khởi động lại API |
| Google báo *Access blocked / redirect_uri_mismatch* | `GOOGLE_REDIRECT_URI` khác với URI đã khai báo; hoặc thiếu `GOOGLE_CLIENT_ID` |
| Đăng nhập Google xong gặp trang 404 tại `.../sinhvien-market/auth/google/callback` | `.env` còn giá trị cũ thời XAMPP (thư mục con `sinhvien-market`). Đổi `GOOGLE_REDIRECT_URI` thành `http://localhost:3000/auth/google/callback`, khai báo URI này trong Google Cloud Console, rồi khởi động lại API |
| Đăng nhập Google xong vẫn ở trang đăng nhập | Đang mở bằng `127.0.0.1`; hãy dùng `localhost` |
| Mở trang PHP cũ (ví dụ `:8081/login`) gặp lỗi 503 "chưa cấu hình giao diện" | `.env` thiếu `NEXT_APP_URL` (trước đây lỗi này gây vòng lặp chuyển hướng) |
| Tìm kiếm hiện "đang tìm theo từ khóa" (dải màu vàng) | Gemini chưa cấu hình, hết hạn mức hoặc quá tải. Kết quả vẫn đúng nhưng chỉ dựa trên từ khóa |
| Bot không tự trả lời tin nhắn | Model chat bị đóng hoặc quá tải; xem log PHP dòng `Google AI API Error (model)` rồi đổi `GEMINI_CHAT_MODEL` |
| Chat không tức thời; log PHP có `Pusher trigger failed: HTTP 400` | Thông tin Pusher sai cụm hoặc app đã bị xóa. Tạo app mới, điền lại 4 khóa `PUSHER_*` |
| `tsc` báo `Cannot find name 'LayoutProps'` | Chưa chạy `npm run build` hoặc `npm run dev` lần nào (Next sinh kiểu khi chạy) |
| Build APK báo `Could not find or load main class org.gradle.wrapper.GradleWrapperMain` | Đường dẫn thư mục có dấu tiếng Việt; chép `mobile/` sang đường dẫn không dấu rồi build (xem `mobile/README.md`) |
| App Android báo không kết nối được máy chủ | Sai địa chỉ ở *Tôi → Cài đặt máy chủ*; điện thoại thật cần IP LAN của máy tính và `next start -H 0.0.0.0` |
