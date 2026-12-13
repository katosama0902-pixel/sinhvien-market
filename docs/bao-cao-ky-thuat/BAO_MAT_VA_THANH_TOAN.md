# Bảo mật và thanh toán của SinhVienMarket

Cập nhật 13/12/2026. Mọi nội dung dưới đây đối chiếu trực tiếp với mã nguồn (đường dẫn ghi trong ngoặc) và các bộ kiểm thử đang chạy.

## 1. Tổng quan kiến trúc bảo mật

```
Trình duyệt / app ──HTTPS──► Next.js (proxy.ts, rewrites /api/*) ──► PHP API (index.php → Router → Controller)
                                                                       │
                       cookie phiên HttpOnly + token CSRF               ├─ Middleware / ApiController: đăng nhập, khóa, phiên đơn
                                                                       ├─ AccessControl: vai trò + quyền (RBAC)
                                                                       ├─ Kiểm tra dữ liệu vào, ảnh, nội dung
                                                                       └─ MariaDB (PDO prepared statements)
```

Phân lớp phòng thủ:
1. Tầng HTTP: header bảo mật, cookie phiên an toàn.
2. Tầng phiên: CSRF, giới hạn tần suất, mỗi tài khoản một phiên.
3. Tầng phân quyền: vai trò và quyền theo từng API.
4. Tầng dữ liệu: kiểm tra đầu vào, chặn HTML, kiểm tra ảnh, kiểm duyệt nội dung.
5. Tầng thanh toán: chữ ký HMAC, đối chiếu số tiền, xử lý trùng lặp (idempotent).

## 2. Tài khoản, đăng nhập và phiên

| Cơ chế | Cách làm | Mã nguồn |
|---|---|---|
| Băm mật khẩu | `password_hash` (bcrypt mặc định của PHP), so khớp bằng `password_verify`. Câu trả lời bảo mật cũng được băm, không lưu dạng thô. | `app/models/User.php`, `NextApiController::login` |
| Chính sách mật khẩu | Tối thiểu 8 ký tự, có chữ hoa và chữ số. Áp dụng khi đăng ký, đổi mật khẩu và đặt lại mật khẩu. | `NextApiController::register / updatePassword / resetPassword` |
| Xác minh email bằng OTP | OTP 6 số, sinh bằng `random_int`, hết hạn sau 15 phút. Nhập sai 5 lần thì phiên xác minh bị hủy. Gửi lại tối đa 3 lần trong 10 phút. So sánh bằng `hash_equals`. | `verifyOtp`, `resendOtp` |
| Chống dò mật khẩu | 2 bộ đếm trong 15 phút: 5 lần sai cho mỗi cặp (IP, email) và 30 lần sai cho mỗi IP, vượt thì trả **429**. Nhờ vậy cả phòng KTX dùng chung Wi-Fi không bị khóa oan, nhưng vẫn chặn được việc thử nhiều tài khoản. | `NextApiController::login`, model `LoginAttempt` |
| Thông báo lỗi chung | Sai email, sai mật khẩu và sai cổng đăng nhập đều trả cùng thông báo "Email hoặc mật khẩu không chính xác", không cho biết email có tồn tại hay không. | `login` |
| Cổng đăng nhập theo vai trò | Sinh viên chỉ vào được cổng sinh viên. Cổng quản trị nhận admin và cán bộ KTX (`dorm_manager`, `service_staff`). Trên Next.js, trang `/admin-login` trả 404; cổng thật nằm ở đường dẫn bí mật `ADMIN_LOGIN_PATH`, có `noindex` và `no-store`. | `login`, `frontend/proxy.ts` |
| Chống cố định phiên | `session_regenerate_id(true)` sau mỗi lần đăng nhập, xác minh OTP hoặc đăng nhập Google. | `NextApiController`, `GoogleAuthController` |
| Mỗi tài khoản một phiên | Lúc đăng nhập, phiên nhận một token ngẫu nhiên, đồng thời token này được ghi vào DB. Mỗi request so token của phiên với token trong DB bằng `hash_equals`; lệch thì trả 401 (đăng nhập nơi khác sẽ đẩy phiên cũ ra). | `ApiController::requireApiAuth`, `core/Middleware.php` |
| Thu hồi phiên | Đổi mật khẩu: mọi phiên khác bị đăng xuất. Đặt lại mật khẩu qua email: mọi phiên cũ bị đăng xuất. | `updatePassword`, `resetPassword` |
| Tài khoản bị khóa | API trả **423**, chỉ cho xem thông tin khóa (lý do, thời hạn). Không đăng nhập được bằng Google khi đang bị khóa. | `requireApiAuth`, `lockedInfo` |
| Đăng nhập Google | Từ chối email Google chưa xác minh, tránh bị chiếm tài khoản qua email trùng. Admin không được đăng nhập bằng Google. | `GoogleAuthController` (báo cáo W9) |
| Quên mật khẩu | Trả lời câu hỏi bảo mật, sau đó liên kết đặt lại mật khẩu được **gửi qua email**, không trả về trình duyệt. Token 32 ký tự hex, hết hạn sau 15 phút. Mỗi tài khoản được thử 5 câu trả lời và mỗi IP 20 câu trả lời trong 15 phút; giới hạn lưu trong DB nên mở phiên mới cũng không reset được. | `forgotPasswordAnswer`, model `RateLimiter` |
| Lịch sử đăng nhập | Ghi IP, thiết bị, đánh dấu thiết bị mới; người dùng xem trong hồ sơ. | `LoginSession`, `profileMe` |

## 3. Bảo vệ request và trình duyệt

| Cơ chế | Chi tiết |
|---|---|
| CSRF | Token 64 ký tự hex (`random_bytes(32)`) lưu trong phiên. Mọi API ghi dữ liệu gọi `requireCsrf()`: header `X-CSRF-Token` phải khớp (so bằng `hash_equals`), thiếu hoặc sai thì trả **403**. Token rỗng luôn bị từ chối. Frontend lấy token qua `GET /api/auth/csrf`. |
| Cookie phiên | `HttpOnly`, `SameSite=Lax`, tự bật `Secure` khi chạy HTTPS, `use_strict_mode` từ chối session id không do server cấp. (`index.php`) |
| Header HTTP | `X-Frame-Options: SAMEORIGIN` (chống clickjacking), `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy` tắt camera/micro/định vị/thanh toán cho trang PHP cũ, có Content-Security-Policy. Ảnh lấy từ DB trả kèm `nosniff`. |
| SQL injection | Mọi truy vấn dùng PDO prepared statement. E2E thử `' OR 1=1 --` ở ô tìm kiếm và ở id sản phẩm: không lỗi, không lộ dữ liệu. |
| XSS | React tự escape khi hiển thị. Ngoài ra API **từ chối** tiêu đề/mô tả chứa thẻ HTML, `<!--` hoặc `javascript:` (422), không chỉ dựa vào AI. Liên kết banner chỉ nhận đường dẫn nội bộ (`/…`) hoặc `http(s)://`; `javascript:`, `//host` và các dạng khác bị thay bằng `/products` (`safeBannerHref`). |
| CSV injection (BUG-22) | Khi admin xuất CSV, ô bắt đầu bằng `= + - @`, tab hoặc CR được thêm dấu `'` để Excel không chạy công thức. (`AdminApiController`) |
| Tải ảnh lên | Giới hạn dung lượng (ảnh tin 3 MB, biên lai 3 MB, avatar 10 MB, banner sự kiện 2 MB). MIME do server tự nhận diện (`finfo`/`mime_content_type`), phải khớp với `getimagesize`; ảnh hỏng bị từ chối (BUG-06). Ảnh lưu trong DB (bảng `product_images`...), không lưu thành file chạy được trên web server. |
| Kênh realtime (Pusher) | Chỉ ký được kênh `private-chat.{id}` của chính mình; nghe kênh người khác trả 403, khách trả 401. |
| Giới hạn tần suất AI | Tìm kiếm AI: khách 10 lượt / 5 phút, người dùng 30 lượt. Tư vấn giá và nghiên cứu giá thị trường cũng có hạn mức theo người dùng (`RateLimiter`). Đăng ký: 3 tài khoản / 10 phút cho mỗi phiên. |

## 4. Phân quyền (RBAC) và chống truy cập trái phép (IDOR)

- **Vai trò:** `student`, `admin`, cùng các vai trò KTX gắn thêm cho tài khoản sinh viên: `dorm_manager` (cán bộ quản lý), `service_staff` (kỹ thuật).
- **Quyền chi tiết:** mỗi API KTX kiểm tra một quyền cụ thể (`requirePermission`), ví dụ:
  - `residence.application.review`, `residence.contract.manage`;
  - `residence.finance.pay` / `.read` / `.manage`;
  - `residence.notice.read` / `.manage`;
  - `residence.operations.dashboard.read`, `residence.ai.repair.classify`, `residence.ai.rules_assistant.use`.

  Ví dụ cụ thể: chỉ `dorm_manager` và `admin` có `residence.notice.manage`, nên chỉ hai vai trò này đổi được banner sự kiện; kỹ thuật viên và sinh viên nhận 403.
- **Chủ sở hữu dữ liệu:** mọi thao tác trên giao dịch đều kiểm tra người gọi:
  - xem thông tin thanh toán, khởi tạo MoMo/ZaloPay, gửi biên lai: người gọi phải là **người mua**;
  - xác nhận đã nhận tiền: người gọi phải là **người bán**.

  Gọi id giao dịch của người khác sẽ nhận 404, nên không dò được giao dịch có tồn tại hay không.
- **Hồ sơ công khai** không trả email, mật khẩu hay OTP; E2E kiểm tra lại điều này mỗi vòng.
- **Gần tôi:** người bán chỉ được định vị theo **tòa KTX**, khoảng cách làm tròn, không trả tọa độ cá nhân. Vị trí thiết bị chỉ dùng trong request, không lưu.
- **Admin:** sinh viên gọi API admin (dashboard, duyệt tin, khóa người dùng) nhận 401/403; E2E kiểm tra mỗi vòng.

## 5. An toàn nội dung (kiểm duyệt tin đăng)

1. **Luật cứng** (`LocalContentPolicy`): chặn ngay hàng cấm theo pháp luật Việt Nam:
   - ma túy; thuốc lá điện tử/nung nóng (Nghị quyết 173/2024/QH15); vũ khí, công cụ hỗ trợ;
   - động vật hoang dã; giấy tờ tùy thân, tài khoản ngân hàng; bằng cấp giả, thi hộ;
   - cờ bạc, cá độ; nội dung 18+, bạo lực.

   Từ ngữ nghi vấn (rượu, pháo hoa, tài khoản game…) không bị chặn mà chuyển cho Admin xem.
2. **Gemini** xem cả chữ lẫn ảnh trong một lần gọi; AI lỗi thì tin chuyển sang "cần Admin duyệt", không tự lên sàn.
3. **Sàng lọc ảnh bằng vector:** phát hiện ảnh trùng, ảnh giống hàng cấm (`ListingImageGuard`).
4. **Hàng đợi kiểm duyệt** (`MODERATION_HOLD`): tin sạch vẫn chờ 1–5 phút rồi mới lên sàn, giống quy trình của các sàn lớn.
5. **Bot trả lời chat** (`ChatbotGuard`):
   - không tiết lộ địa chỉ, phòng, số điện thoại, email, MSSV của người bán;
   - không hứa giảm giá thay người bán;
   - không kéo giao dịch ra ngoài nền tảng;
   - bỏ qua lệnh chèn trong tin nhắn của người mua.

Chi tiết xem [BAO_CAO_KIEM_DUYET_ANH.md](./BAO_CAO_KIEM_DUYET_ANH.md).

## 6. Thanh toán

### 6.1. Các phương thức

| Phương thức | Ai xác nhận đã trả tiền | Ghi chú |
|---|---|---|
| **COD** (tiền mặt khi gặp) | Không cần xác nhận trước; người bán chuyển đơn sang "đang giao" ngay | Phù hợp giao dịch trong KTX, gặp ở điểm hẹn an toàn |
| **Chuyển khoản ngân hàng** | **Người bán**, sau khi người mua tải biên lai | Hệ thống tạo mã **VietQR** từ tài khoản ngân hàng của người bán, đúng số tiền, nội dung `DH <mã đơn>` |
| **MoMo** (sandbox) | **Cổng MoMo**: IPN server-to-server hoặc trang trả về, có chữ ký | Ví MoMo / ATM nội địa |
| **ZaloPay** (sandbox) | **Cổng ZaloPay**: callback có `mac` | |

Lưu ý quan trọng:
- Hệ thống **không giữ tiền hộ** (không phải ví trung gian/escrow). Tiền đi thẳng từ người mua sang người bán. Nền tảng chỉ ghi nhận trạng thái và lưu bằng chứng.
- MoMo/ZaloPay đang dùng **môi trường sandbox**: không có tiền thật. Khóa bí mật lấy từ `.env` (`MOMO_*`, `ZALOPAY_*`), không viết cứng trong mã.

### 6.2. Vòng đời đơn hàng

```
              tạo đơn (sản phẩm được GIỮ CHỖ ngay: status = sold)
                 │
            [pending] ──người mua hủy (chưa xác nhận, chưa có biên lai)──► [cancelled] → sản phẩm mở bán lại
                 │      ──người bán hủy───────────────────────────────────►
   đã thanh toán (MoMo/ZaloPay/người bán xác nhận chuyển khoản) hoặc COD
                 │
           [shipping] ──người bán──► [delivered] ──người mua──► [completed] → đánh giá
                 └──────────────người mua xác nhận đã nhận───────────────►
```

Các quy tắc được kiểm tra ở server, trong transaction có khóa dòng `SELECT … FOR UPDATE`:

| Quy tắc | Lý do |
|---|---|
| Khi tạo đơn, sản phẩm khóa dòng (`findByIdForUpdate`) rồi chuyển sang `sold`, với **mọi** phương thức, kể cả MoMo (BUG-02) | Hai người mua cùng lúc không thể cùng tạo đơn cho một món hàng |
| Không mua được sản phẩm của chính mình; sản phẩm phải đang `active` và loại `sale` | Chống tự mua để buff uy tín |
| Giá đơn = giá niêm yết, hoặc giá đã thỏa thuận trong chat nếu thấp hơn | Người mua không tự sửa được số tiền gửi lên |
| Chỉ chuyển sang "đang giao" khi đã thanh toán (trừ COD) | Người bán không giao khi chưa nhận tiền |
| Người mua chỉ tự hủy được khi đơn còn `pending` (BUG-09) | Người bán đã xác nhận thì phải do người bán hủy |
| Không hủy được đơn đã trả tiền hoặc đã có biên lai | Tránh tranh chấp |
| Xác nhận chuyển khoản bắt buộc có biên lai trong DB | Không xác nhận "khống" |
| Hủy đơn thì sản phẩm mở bán lại và bên kia nhận thông báo | |
| Đấu giá: `lockAndBuy` khóa phiên đấu giá, chỉ một người chốt được | |

### 6.3. Bảo vệ cổng thanh toán (MoMo/ZaloPay)

1. **Ký yêu cầu:** đơn gửi sang cổng được ký HMAC-SHA256 bằng khóa bí mật theo đặc tả của MoMo/ZaloPay.
2. **Kiểm tra URL thanh toán:** cổng trả `payUrl`; server chỉ chuyển người dùng tới URL `https` có host hợp lệ.
3. **Xác minh chữ ký callback trước khi làm bất cứ việc gì khác:**
   - MoMo: tính lại HMAC trên đủ 13 trường theo đúng thứ tự, đồng thời kiểm tra `partnerCode`;
   - ZaloPay: tính `mac` bằng `key2`;
   - so bằng `hash_equals`; thiếu khóa thì luôn từ chối (fail closed).
4. **Đối chiếu giao dịch** (`PaymentWebhookGuard`):
   - mã đơn phải đúng mẫu (`SVMkt_<id>_<time>` / `yymmdd_<id>`);
   - phương thức của đơn phải trùng cổng gửi callback;
   - **số tiền phải khớp chính xác** với số tiền trong DB;
   - với ZaloPay, `app_id` phải khớp.
5. **Idempotent:** callback lặp lại cho đơn đã `paid` trả "already processed", không cập nhật lần hai. Chỉ đơn `pending` mới được đánh dấu đã trả.
6. **Mã phản hồi đúng chuẩn cổng:** MoMo IPN trả 401 khi sai chữ ký, 400 khi sai đơn, 204 khi xong; ZaloPay trả `return_code` −1/0/1.

### 6.4. Thanh toán phí KTX

Sinh viên ghi nhận thanh toán hóa đơn KTX (tiền mặt / chuyển khoản / khác, kèm mã tham chiếu); khoản này ở trạng thái **chờ đối soát**. Cán bộ có quyền `residence.finance.manage` xác nhận hoặc từ chối. Hóa đơn tạo nhầm chỉ hủy được khi chưa có khoản thanh toán nào được xác nhận.

### 6.5. Tài khoản ngân hàng người bán (BUG-25)

- Mã ngân hàng: chữ và số, 2–20 ký tự (ví dụ `VCB` hoặc mã BIN `970436`).
- Số tài khoản: chỉ gồm chữ số, 6–30 ký tự.
- Tên ngân hàng, tên chủ tài khoản: tối đa 100 ký tự.

Thông tin này chỉ hiện cho người mua của đơn chuyển khoản tương ứng.

## 7. Kiểm thử chứng minh

| Bộ kiểm thử | Nội dung liên quan |
|---|---|
| `tests/Unit/ApiRequestSecurityTest.php` | CSRF qua header; token sai hoặc rỗng bị từ chối |
| `tests/Unit/PaymentSignatureTest.php` | Chữ ký MoMo đúng thì nhận, sửa 1 trường thì từ chối; ZaloPay thiếu khóa thì từ chối |
| `tests/Unit/PaymentWebhookGuardTest.php` | Callback phải khớp phương thức, mã đơn, số tiền |
| `tests/Unit/PaymentWebhookProcessorTest.php` | Sai chữ ký bị chặn trước khi đọc DB; chỉ đánh dấu đã trả một lần; callback trùng được bỏ qua |
| `scripts/qa/full_e2e.py`, mục K + R | Phân quyền admin, thiếu CSRF, kênh realtime, SQL injection, XSS, dò mật khẩu (429), API công khai không lộ mật khẩu/OTP/email; hồi quy BUG-02 (giữ chỗ), BUG-09 (hủy đơn), BUG-22 (CSV), BUG-25 (ngân hàng) |

Kết quả gần nhất (13/12): PHPUnit 186/186; E2E API 452/452 và UI 63/63 (vòng 20, sau khi thêm bản đồ "Gần tôi" và giới hạn thời gian gọi Gemini).

## 8. Hạn chế còn lại và hướng cải thiện

Phần này nêu trung thực để đưa vào mục "Kiến nghị" của báo cáo.

1. **Lộ email đã đăng ký ở bước quên mật khẩu.** API lấy câu hỏi bảo mật (`POST /api/auth/password/forgot/question`) trả "Email không tồn tại" (404), nên có thể dò xem email nào đã đăng ký. Nên trả một thông báo chung cho mọi trường hợp.
2. **Token đặt lại mật khẩu lưu dạng thô** (dùng chung cột `otp_code`). Nên lưu bản băm SHA-256 và tách thành bảng riêng.
3. **CSP của các trang PHP cũ** vẫn cho phép `unsafe-inline` / `unsafe-eval` (vì Alpine.js). Giao diện chính Next.js không phụ thuộc vào điều này; bước sau là dùng CSP theo nonce.
4. **Giới hạn đăng ký theo phiên** (3 lần / 10 phút) có thể bị vượt bằng cách xóa cookie. Nên chuyển sang `RateLimiter` theo IP như phần quên mật khẩu.
5. **Chuyển khoản không có đối soát tự động:** người bán tự xác nhận sau khi xem biên lai. Bản thương mại cần webhook ngân hàng hoặc dịch vụ đối soát (Casso, SePay…) và cơ chế giữ tiền trung gian.
6. **MoMo/ZaloPay ở sandbox:**
   - IPN cần `APP_URL` công khai, còn khi chạy local chỉ trang trả về (cũng có xác minh chữ ký) cập nhật trạng thái;
   - khi `APP_ENV=local` thì cURL tới MoMo tắt kiểm tra chứng chỉ, phải bật lại khi triển khai thật;
   - hoàn tiền và khiếu nại chưa có quy trình riêng.
7. **Giao dịch trao đổi (exchange)** chưa có quy trình chốt, nên API trả 422 có chủ đích.
