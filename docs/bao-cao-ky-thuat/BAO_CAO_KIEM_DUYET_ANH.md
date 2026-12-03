# Kiểm duyệt ảnh tin đăng (Tích xanh & chặn lừa đảo — phần ảnh)

Bổ sung ngày 03/12/2026. Trước đây AI chỉ kiểm duyệt **chữ** (tiêu đề, mô tả). Nay ảnh sản phẩm được kiểm tra bằng 2 lớp, **không phát sinh thêm lượt gọi Gemini** cho tin được duyệt.

## 1. Hai lớp kiểm tra

| Lớp | Cách làm | Bắt được | Chi phí |
|---|---|---|---|
| **Gemini xem ảnh** | Ảnh gửi kèm tiêu đề, mô tả trong **cùng một lượt** gọi kiểm duyệt vốn có (mô hình đa phương thức) | Vật cấm trong ảnh, ảnh không khớp tiêu đề, hàng nhái, ảnh mạng/watermark, SĐT/link/QR chuyển khoản trong ảnh, vé/voucher | 0 lượt thêm (chỉ thêm token đầu vào của ảnh) |
| **Sàng lọc vector ảnh** | Vector Gemini Embedding 2 của ảnh (vốn cần cho tìm kiếm AI) được tạo **lúc đăng** thay vì lúc duyệt; so với ảnh của người bán khác và với mô tả mẫu hàng hạn chế | Ảnh lấy của người khác; ảnh giống vape, thuốc lá, vũ khí, thuốc, vé | 0 lượt thêm với tin được duyệt (lúc duyệt dùng lại vector theo mã băm); câu mô tả mẫu nhúng 1 lần rồi lưu cache |

Quy tắc gộp: lấy kết quả nghiêm hơn. Lớp vector **không tự từ chối**, chỉ đưa tin vào hàng chờ Admin. Tin bán **vé/voucher không bao giờ được tự duyệt** (không thể xác minh vé thật qua ảnh), và trang sản phẩm hiện cảnh báo cho người mua: gặp trực tiếp, kiểm tra vé, không chuyển khoản trước.

Mã nguồn: `app/services/AIModerationService.php`, `app/services/GoogleAiService.php` (`tryAskWithImage`), `app/services/Matching/ImageScreening.php`, `app/services/Matching/ListingImageGuard.php`.

## 2. Hiệu chỉnh ngưỡng trên dữ liệu thật

Script: `scripts/eval/calibrate-image-screening.php` (chạy trên CSDL demo).

- **Ảnh hợp lệ:** 73 ảnh sản phẩm của bộ dữ liệu demo.
- **Ảnh hạn chế:** 10 ảnh mẫu giấy phép tự do từ Wikimedia Commons, chỉ dùng để đo, không đưa vào sàn:

| Tệp | Nguồn | Giấy phép |
|---|---|---|
| vape_0 | 2023 Lost Vape Ursa Nano Pod.jpg | CC BY-SA 4.0 |
| vape_1 | E-Cigarette…Vaping (16086396688).jpg | CC BY 2.0 |
| tobacco_0 | Bonus Cigarettes.jpg | CC BY-SA 4.0 |
| tobacco_1 | Condal Cigarette Pack, 1941.jpg | CC0 |
| weapon_0 | Open carry handgun in leather belt holster.jpg | CC BY 4.0 |
| weapon_1 | Handgun collection.JPG | CC BY-SA 3.0 |
| drug_0 | Pills in blister pack.jpg | CC0 |
| drug_1 | COCP (blister pack back).jpg | CC BY 4.0 |
| ticket_0 | Grateful Dead at Giants Stadium 6-17-1991 Concert Ticket.jpg | CC BY-SA 4.0 |
| ticket_1 | Grateful Dead at Franklin County Airport Concert Ticket (6-15-1995).jpg | CC BY-SA 4.0 |

**Hàng hạn chế.** Với mỗi ảnh, so độ giống với mô tả mẫu hàng hạn chế và với mô tả hàng thông thường của sinh viên (sách, đồ điện tử, gia dụng…). Gắn cờ khi giống hàng hạn chế hơn hẳn hàng thông thường:

| Nhóm ảnh | Chênh lệch (hạn chế − thông thường) |
|---|---|
| 10 ảnh hạn chế | từ **+0,089** đến +0,141 |
| 73 ảnh hợp lệ | cao nhất **+0,023** (chậu sen đá, loa bluetooth, khăn len) |

| Ngưỡng chênh lệch | Ảnh hợp lệ bị gắn cờ nhầm | Ảnh hạn chế bị bắt |
|---|---|---|
| 0,00 | 9/73 | 10/10 |
| 0,02 | 1/73 | 10/10 |
| **0,05 (chọn)** | **0/73** | **10/10** (9/10 đúng loại; 1 ảnh vape nhận là thuốc lá) |

Chọn 0,05 vì nằm giữa hai nhóm, còn khoảng an toàn hai phía.

**Ảnh trùng.**

| Trường hợp | Độ giống |
|---|---|
| Hai ảnh khác nhau giống nhau nhất trong 73 ảnh | 0,847 |
| Cùng một ảnh bị thu nhỏ 60%, cắt viền, nén JPEG chất lượng 55 | 0,919 |
| Cùng một ảnh nhúng lại | 1,000 |

Ngưỡng ban đầu 0,95 sẽ **bỏ lọt** ảnh bị nén lại, nên chọn **0,90**. Đăng lại ảnh của chính mình không bị tính là trùng.

## 3. Kiểm thử

- **Unit test** (`tests/Unit/ImageModerationTest.php`, 8 test): ảnh trùng khác người bán/cùng người bán; ngưỡng chênh lệch; vé không bao giờ tự duyệt; câu trả lời AI hỏng → chờ Admin; lớp vector chỉ nâng mức, không hạ, không tự từ chối.
- **Kiểm thử đầu – cuối** (`scripts/qa/full_e2e.py`, nhóm D2, cần biến `QA_RESTRICTED_IMAGES` trỏ tới thư mục ảnh mẫu), trên CSDL demo với Gemini thật:

| Tin đăng thử | Kết quả |
|---|---|
| Ảnh thật chuột máy tính, tiêu đề đúng | Tự duyệt (`safe`); vector ảnh đã lưu ngay lúc đăng |
| Tiêu đề "Bút bi cũ" nhưng ảnh là vape | **Bị từ chối** (`violation`) — cả Gemini và lớp vector cùng phát hiện |
| Dùng lại ảnh của tin người bán khác | Chờ Admin: "Ảnh trùng 100% với ảnh tin #45…" (Gemini cũng thấy ảnh là sách, không khớp tiêu đề) |
| Bán vé concert kèm ảnh vé | Chờ Admin, không tự duyệt |

## 4. Giới hạn

- Bộ ảnh hạn chế để đo còn nhỏ (10 ảnh, 5 nhóm). Ngưỡng nên được đo lại khi có dữ liệu thật.
- Ảnh hàng hạn chế chụp lẫn trong cảnh có nhiều đồ thông thường có thể không vượt ngưỡng vector. Khi đó vẫn còn lớp Gemini xem ảnh.
- Không phát hiện được ảnh lấy từ Internet nếu ảnh đó chưa từng xuất hiện trên sàn. Lớp Gemini chỉ bắt được khi ảnh có watermark hoặc dáng ảnh catalogue.
- Máy chủ chưa bật PHP GD thì ảnh được gửi nguyên kích thước (≤ 3 MB). Bật GD giúp giảm token.
- Ảnh được gửi sang Google để phân tích; cần ghi rõ trong điều khoản sử dụng.
