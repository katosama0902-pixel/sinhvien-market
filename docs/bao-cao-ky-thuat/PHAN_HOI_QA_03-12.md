# Phản hồi báo cáo kiểm thử ngày 03/12/2026

Phản hồi cho 2 tài liệu Trân gửi: `BAO_CAO_BUG_TONG_HOP_SINHVIENMARKET_2026-12-03.txt` (BUG-01…BUG-25) và `BANG_TEST_CASE_SINHVIENMARKET_2026-12-03.csv` (TC-01…TC-41). Mỗi lỗi được tái hiện trên bản chạy thật (DB demo, API PHP, Next.js production build) trước khi sửa, sau đó có test hồi quy riêng để lỗi không quay lại.

## 1. Kết luận từng mục

| Mã | Kết luận | Đã làm |
|---|---|---|
| BUG-01 | Không tái hiện được trên bản build production; vẫn sửa phòng ngừa | Ô "Gần tôi" chỉ hiện sau khi trang hydrate xong |
| BUG-02 | Lỗi thật | Giá, giá đấu, đề nghị giá: chỉ nhận số nguyên hoặc dạng `1.000.000`, trong khoảng 1.000–1.000.000.000 đ |
| BUG-03 | **Thiết kế, cần nhóm quyết định** | Tài khoản quản lý KTX là tài khoản sinh viên được phân quyền, nên đăng nhập ở cổng sinh viên. Cổng admin báo "sai mật khẩu" dễ gây hiểu nhầm |
| BUG-04, 05, 06 | Lỗi thật: nhập dữ liệu quá dài/sai gây HTTP 500 | Giới hạn độ dài hồ sơ, mô tả tin, tài khoản ngân hàng; trả 422 kèm thông báo |
| BUG-07 | Lỗi thật: tin nhắn hiện `&amp;` | Bỏ mã hóa HTML 2 lần trong API/Pusher (giao diện React đã tự chống XSS) |
| BUG-08 | Lỗi thật | Ô CSV bắt đầu bằng `= + - @` được thêm `'` để Excel không chạy công thức |
| BUG-09 | **Tính năng chưa có** | Người mua chưa hủy được đơn đang chờ; hiện chỉ người bán hủy được |
| BUG-10, 11 | Lỗi thật | Ảnh tải lên phải đúng là ảnh (kiểm tra nội dung, không chỉ đuôi file) |
| BUG-12 | Lỗi thật: đổi bán kính nhanh hiện kết quả cũ | Chỉ áp dụng phản hồi của lần bấm cuối |
| BUG-13 | Lỗi thật: tìm lại cùng từ khóa sau lỗi không gửi lại | Mỗi lần bấm Tìm đều gửi request |
| BUG-14 | **Không phải lỗi** | "Giá từ" được lọc ngay trên trình duyệt; đã có test xác nhận |
| BUG-15 | Lỗi thật: bấm đúp "Hẹn ở đây" gửi 2 lần, lỗi không báo | Khóa nút khi đang gửi, hiện thông báo lỗi |
| BUG-16 | Lỗi thật | Nhãn phương thức thanh toán và trạng thái ki-ốt hiển thị tiếng Việt |
| BUG-17 | Lỗi thật | Thanh toán MoMo cũng chuyển tin sang "đã bán" như COD |
| BUG-18 | Lỗi thật | Giờ kết thúc giveaway hiểu theo giờ Việt Nam, phải ở tương lai |
| BUG-19 | Lỗi thật | Chọn bán kính bằng phím mũi tên / Home / End |
| BUG-20 | Lỗi thật (XSS) | Link banner chỉ nhận `http(s)` hoặc đường dẫn nội bộ; trang chủ bỏ qua link cũ không an toàn |
| BUG-21 | Lỗi thật | Đặt lại mật khẩu đăng xuất mọi phiên cũ; đổi mật khẩu giữ phiên hiện tại; giới hạn số lần trả lời câu hỏi bảo mật |
| BUG-22 | Lỗi thật | Link thông báo trúng giveaway trỏ đúng `/#giveaway` |
| BUG-23 | Lỗi thật: lưu hồ sơ làm trống lịch sử đăng nhập | API hồ sơ trả kèm lịch sử đăng nhập |
| BUG-24 | Lỗi thật | Danh mục không tồn tại khi gợi ý giá → 422 |
| BUG-25 | Lỗi thật | URL ảnh dùng đường dẫn tương đối, không lộ cổng backend |
| Ghi chú vận hành 1 | Lỗi thật | Khóa đăng nhập theo cặp IP + email (5 lần) và theo IP (30 lần), không khóa nhầm người khác |

TC-33…TC-35 (AI, Pusher) không chạy được trên máy Trân vì thiếu khóa API; trên máy có khóa thì đều đạt.

## 2. Lỗi tìm thêm trong lúc kiểm tra lại

| Lỗi | Đã sửa |
|---|---|
| Ngày kết thúc giveaway mặc định nằm ở quá khứ (cố định 15/11) | Mặc định là 7 ngày sau, 20:00 |
| Trang hồ sơ hiện chữ của chế độ mock khi chạy thật | Đổi lời hiển thị |
| Kiểm duyệt AI có lần duyệt tin chứa `<img onerror>` | Tiêu đề/mô tả chứa thẻ HTML bị từ chối ngay (422), không phụ thuộc AI; dấu `<` thông thường vẫn dùng được |
| Phiên đăng nhập cũ (trước khi có session token) vẫn được chấp nhận ở một số API | Mọi API kiểm tra token phiên và trạng thái khóa tài khoản |
| Gửi tin chat giữ khóa session suốt lúc AI trả lời tự động (Apache mod_php) | Nhả session trước khi chạy tác vụ nền |
| Gemini quá tải làm đăng tin lỗi 500 (2 model × 20 s vượt giới hạn 30 s của PHP); proxy Next cắt ở 30 s; trình duyệt tự hủy ở 15 s dù tin đã được tạo | Thời gian chờ AI tính chung cho cả chuỗi model; đăng tin được tối đa 60 s ở PHP, 70 s ở proxy và trình duyệt |

## 3. Kiểm tra lại

Sau khi sửa xong, toàn bộ bộ test được chạy lại **4 vòng liên tiếp**, mỗi vòng khôi phục DB demo về bản gốc:

| Vòng | API đầu – cuối | Trình duyệt |
|---|---|---|
| 1 | 378/378 | 42/42 |
| 2 | 377/377 | 42/42 |
| 3 | 379/379 | 42/42 |
| 4 | 378/378 | 42/42 |

Số bước API thay đổi nhẹ giữa các vòng vì bước "Admin duyệt tin" chỉ chạy khi AI để tin ở trạng thái chờ (lúc Gemini bận). PHPUnit 130/130, Vitest 57/57, ESLint và TypeScript 0 lỗi, build production thành công.

Test hồi quy mới: nhóm **R** trong `scripts/qa/full_e2e.py`, nhóm **UI-10** trong `scripts/qa/ui_e2e.cjs`, và `tests/Unit/QaRegressionHelpersTest.php`.

### Bổ sung: trang Sản phẩm chỉ hiện 50 tin

Phát hiện khi chạy thử: trang `/products` chỉ tải 50 tin mới nhất (API giới hạn 50 tin/lần) và không có cách xem tiếp, nên 61/111 tin đang bán chỉ tìm được qua tìm kiếm hoặc lọc. Dòng "Hiển thị 50 sản phẩm đã được Admin kiểm duyệt" còn dễ làm người xem hiểu là chỉ có 50 tin được duyệt.

Đã sửa:

- API `GET /api/marketplace/products` trả thêm `meta = {total, page, limit, hasMore}`, tính theo đúng bộ lọc đang chọn. `data` giữ nguyên dạng cũ.
- Trang Sản phẩm có nút **"Xem thêm (còn N sản phẩm)"**, mỗi lần tải thêm 50 tin cho đến hết. Dòng mô tả đổi thành "Đang hiển thị 50 / 111 sản phẩm đã được Admin kiểm duyệt".
- Test mới: 3 bước API (tổng số khớp qua mọi trang, `hasMore`, tổng theo danh mục) và 1 bước trình duyệt (bấm "Xem thêm" đến khi hiện đủ 111/111 tin).

Kiểm tra lại sau khi sửa, 2 vòng:

| Vòng | API đầu – cuối | Trình duyệt |
|---|---|---|
| 5 | 379/380 | 43/43 |
| 6 | 380/380 | 43/43 |

Bước hỏng ở vòng 5 là "Ảnh hợp lệ được duyệt tự động": Gemini không trả lời kịp nên tin chuyển sang chờ admin duyệt, đúng cơ chế an toàn. Bước này không liên quan tới thay đổi và đã qua ở vòng 6. PHPUnit 130/130, Vitest 57/57, ESLint và TypeScript 0 lỗi.

## 4. Cần nhóm quyết định

1. **BUG-03:** giữ thiết kế hiện tại (quản lý KTX đăng nhập ở cổng sinh viên) và chỉ sửa thông báo ở cổng admin thành "Tài khoản này đăng nhập ở cổng sinh viên", hay cho phép quản lý KTX đăng nhập ở cả cổng admin?
2. **BUG-09:** có làm tính năng người mua tự hủy đơn khi người bán chưa xác nhận không?
