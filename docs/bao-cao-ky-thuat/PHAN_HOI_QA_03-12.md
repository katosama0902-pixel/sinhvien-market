# Phản hồi báo cáo kiểm thử ngày 03/12/2026

Phản hồi cho 2 tài liệu Trân gửi: `BAO_CAO_BUG_TONG_HOP_SINHVIENMARKET_2026-12-03.txt` (BUG-01…BUG-25) và `BANG_TEST_CASE_SINHVIENMARKET_2026-12-03.csv` (TC-01…TC-41). Mỗi lỗi được tái hiện trên bản chạy thật (DB demo, API PHP, Next.js production build) trước khi sửa, sau đó có test hồi quy riêng để lỗi không quay lại.

## 1. Kết luận từng mục

Mã lỗi và tên lỗi theo đúng báo cáo của Trân. Bản trước của bảng này ghi lệch nội dung ở nhiều dòng (ví dụ BUG-02 ghi nội dung của BUG-04); test hồi quy vẫn đặt tên đúng mã, chỉ bảng bị sai.

| Mã | Lỗi Trân báo | Kết luận | Đã làm | Test hồi quy |
|---|---|---|---|---|
| BUG-01 | Hydration mismatch trên `/products` khi đã đăng nhập | Không tái hiện được trên bản build production; vẫn sửa phòng ngừa | Ô "Gần tôi" chỉ hiện sau khi trang hydrate xong | UI |
| BUG-02 | MoMo cho tạo nhiều đơn chờ trên cùng 1 sản phẩm | Lỗi thật | MoMo giữ hàng như COD/chuyển khoản; người thứ hai đặt cùng món nhận 409. Đơn chưa trả tiền được giải phóng khi hủy | API |
| BUG-03 | Nhân sự KTX không đăng nhập được ở `/admin-login` | **Đã làm (12/12, commit 361f0ad)** | Quản lý KTX và nhân viên dịch vụ đăng nhập được ở cổng quản trị và được đưa vào `/admin/residence`; cổng sinh viên giữ nguyên; sinh viên thường vẫn bị từ chối (401) | API |
| BUG-04 | Giá thập phân bị nhân 100 lần, không có trần giá | Lỗi thật | Giá, giá khởi điểm đấu giá: chỉ nhận số nguyên hoặc dạng `1.000.000`, trong khoảng 1.000–1.000.000.000 đ; sai trả 422 | API |
| BUG-05 | Chat cho gửi đề nghị trả giá 999.999.999.999 đ | Lỗi thật | Đề nghị giá phải là số nguyên từ 1.000 đ đến giá niêm yết | API |
| BUG-06 | Ảnh sản phẩm và ảnh đại diện nhận tệp ảnh hỏng | Lỗi thật | Kiểm tra nội dung ảnh (giải mã được mới nhận), không chỉ đuôi file; sai trả 422 | API |
| BUG-07 | Tin nhắn chat bị mã hóa HTML lặp (`&amp;`, `&#039;`…) | Lỗi thật | Bỏ mã hóa HTML 2 lần trong API/Pusher (giao diện React đã tự chống XSS) | API + UI |
| BUG-08 | Giveaway lệch múi giờ −7 tiếng, cho tạo sự kiện đã quá hạn | Lỗi thật | Giờ kết thúc hiểu theo giờ Việt Nam (giờ UTC được đổi đúng), phải ở tương lai | API |
| BUG-09 | Người mua không tự hủy được đơn đang chờ | **Đã làm (12/12, commit 361f0ad)** | Người mua hủy được đơn khi người bán chưa xác nhận; người bán nhận thông báo. Đơn đã chuyển sang đang giao thì người mua không hủy được (409) | API + UI |
| BUG-10 | Mô tả sản phẩm không giới hạn độ dài (nhận 100 KB) | Lỗi thật | Mô tả tối đa 5.000 ký tự; dài hơn trả 422 | API |
| BUG-11 | URL ảnh không đồng nhất giữa các API (`:8081` và đường dẫn tương đối) | Lỗi thật | Mọi API trả đường dẫn ảnh tương đối, không lộ cổng backend | API |
| BUG-12 | Đổi bán kính nhanh trên `/nearby` hiện kết quả cũ | Lỗi thật | Chỉ áp dụng phản hồi của lần bấm cuối | UI |
| BUG-13 | Bấm Tìm lại sau lỗi tạm thời không gửi request mới | Lỗi thật | Mỗi lần bấm Tìm đều gửi request | UI |
| BUG-14 | "Giá từ" bị bỏ qua khi tìm kiếm thông minh | **Không phải lỗi** | "Giá từ" được lọc ngay trên trình duyệt; đã có test xác nhận | UI |
| BUG-15 | "Hẹn ở đây" gửi 2 request khi bấm đúp, không báo lỗi | Lỗi thật | Khóa nút khi đang gửi, hiện thông báo lỗi | UI |
| BUG-16 | Còn mã tiếng Anh thô trên 2 trang Quản trị KTX | Lỗi thật | Nhãn phương thức thanh toán và trạng thái ki-ốt hiển thị tiếng Việt | UI |
| BUG-17 | Gợi ý giá trả 200 rỗng khi `categoryId` không tồn tại | Lỗi thật | Trả 422 kèm thông báo | API |
| BUG-18 | `GET /api/chat/poll` thiếu `conv_id` trả 200 rỗng | Lỗi thật | Trả 400 "Thiếu tham số conv_id" | API |
| BUG-19 | Nhóm chọn bán kính không hỗ trợ phím mũi tên | Lỗi thật | Chọn bán kính bằng phím mũi tên / Home / End | UI |
| BUG-20 | API banner không kiểm tra giao thức liên kết (XSS) | Lỗi thật | Link banner chỉ nhận `http(s)` hoặc đường dẫn nội bộ; trang chủ bỏ qua link cũ không an toàn | API + UI |
| BUG-21 | Giới hạn thử đáp án chỉ theo phiên; đặt lại mật khẩu không thu hồi phiên | Lỗi thật | Giới hạn trả lời câu hỏi bảo mật lưu trên máy chủ, không theo phiên: 5 lần/15 phút cho mỗi tài khoản, 20 lần/15 phút cho mỗi IP; đặt lại mật khẩu đăng xuất mọi phiên cũ; đổi mật khẩu giữ phiên hiện tại | API |
| BUG-22 | Xuất CSV Admin không trung hòa ô có thể bị đọc là công thức | Lỗi thật | Ô bắt đầu bằng `= + - @` được thêm `'` để Excel không chạy công thức | API |
| BUG-23 | Lưu hồ sơ xóa trắng Lịch sử đăng nhập, không kiểm tra độ dài | Lỗi thật | API hồ sơ trả kèm lịch sử đăng nhập; giới hạn độ dài các trường (quá dài trả 422) | API + UI |
| BUG-24 | Thông báo/email trúng giveaway trỏ tới `/giveaways` (404) | Lỗi thật | Link trỏ đúng `/#giveaway` | API |
| BUG-25 | Lưu tài khoản ngân hàng không kiểm tra định dạng, cắt cụt số tài khoản | Lỗi thật | Mã ngân hàng 2–20 ký tự chữ/số, số tài khoản 6–30 chữ số, tên ngân hàng và tên chủ tài khoản tối đa 100 ký tự; sai trả 422, không cắt cụt nữa | API |
| Lưu ý vận hành 1 | Khóa đăng nhập chỉ theo IP (cả mạng KTX bị khóa) | Lỗi thật | Khóa theo cặp IP + email (5 lần) và theo IP (30 lần), không khóa nhầm người khác | API |
| Lưu ý vận hành 2 | Cảnh báo `npm audit` ở devDependencies | Không ảnh hưởng | Bản chạy thật (`--omit=dev`) 0 lỗ hổng, như Trân đã xác minh | – |

Tổng: 23 lỗi thật đã sửa, BUG-03 và BUG-09 đã làm thêm sau khi nhóm quyết định, BUG-14 không phải lỗi, BUG-01 không tái hiện được nhưng đã sửa phòng ngừa. "API" là nhóm R (và nhóm BUG-03/BUG-09) trong `scripts/qa/full_e2e.py`, "UI" là nhóm UI-10 trong `scripts/qa/ui_e2e.cjs`.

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

## 4. Hai mục cần nhóm quyết định — đã chốt và làm xong (12/12)

1. **BUG-03:** chọn cho nhân sự KTX đăng nhập ở cổng quản trị. Quản lý KTX và nhân viên dịch vụ vào thẳng `/admin/residence`; vẫn đăng nhập được ở cổng sinh viên như trước; sinh viên thường bị cổng quản trị từ chối.
2. **BUG-09:** làm tính năng người mua tự hủy đơn khi người bán chưa xác nhận (chưa trả tiền). Người bán nhận thông báo "Đơn hàng đã bị hủy"; đơn đang giao thì không hủy được.

Cả hai nằm trong commit `361f0ad`.

## 5. Kiểm tra lại ngày 13/12

Chạy lại toàn bộ bộ test sau các thay đổi ngày 12–13/12 (vòng 17, DB demo khôi phục về bản gốc trước mỗi bộ):

| Bộ test | Kết quả |
|---|---|
| API đầu – cuối | 423/423 |
| Trình duyệt | 59/59 |
| Các bước mang mã BUG-xx | 63/63 (API) và 11/11 (trình duyệt) |
| PHPUnit | 165 test, 444 assertion, đạt hết |
| Vitest | 59/59 |
| ESLint, TypeScript | 0 lỗi |

Mỗi mã BUG-01…BUG-25 đều có ít nhất 1 bước test hồi quy; không lỗi nào quay lại.
