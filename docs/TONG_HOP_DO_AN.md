# TỔNG HỢP ĐỒ ÁN CHUYÊN NGÀNH — SINHVIEN-MARKET

> Bản tổng hợp một trang cho toàn bộ quá trình. Số liệu chi tiết nằm trong các báo cáo gốc, liệt kê ở [mục 6](#6-tài-liệu-gốc).

- **Đề tài** (cập nhật 19/11/2026): *SinhVien-Market: Nền tảng số hóa ký túc xá tích hợp sàn trao đổi sinh viên, ứng dụng AI đa phương thức ghép nối nhu cầu – sản phẩm dựa trên ngữ cảnh lưu trú.*
- **GVHD:** GV. Dương Thành Phết
- **Nhóm:** Lê Lương Đại Hợp (2380600761) · Nguyễn Bảo Trân (2380602295) — lớp 23DTHC1
- **Ngành / chuyên ngành:** Công nghệ thông tin / Công nghệ phần mềm
- **Thời gian:** 11/10/2026 – 03/01/2027 (12 tuần)
- **Trạng thái (03/12/2026):** hệ thống hoàn thiện, đã gộp vào `main`; đang hoàn thiện báo cáo đồ án và chuẩn bị bảo vệ.

---

## 1. Sản phẩm

Một nền tảng web gồm 2 phân hệ, nối với nhau bằng dữ liệu lưu trú:

| Phân hệ | Chức năng chính |
|---|---|
| **Sàn trao đổi** | Đăng tin (bán, trao đổi, đấu giá ngược) có kiểm duyệt AI cả chữ lẫn ảnh (hàng cấm, ảnh lấy của người khác, vé không tự duyệt); chat thời gian thực, trả giá; đặt mua COD/chuyển khoản VietQR; đánh giá người bán; báo cáo vi phạm; xu thưởng |
| **Ký túc xá** | Hồ sơ lưu trú → hợp đồng → xếp giường → hóa đơn → thanh toán → trả phòng; yêu cầu sửa chữa có phân loại tự động; thông báo; cho thuê ki-ốt; trợ lý tra cứu nội quy |
| **AI ghép nối** (điểm nghiên cứu) | Tìm bằng câu tự nhiên hoặc ảnh: Gemini Embedding 2 (chữ + ảnh cùng không gian) kết hợp BM25 tiếng Việt; ràng buộc cứng/mềm; lọc "gần tôi" theo tòa nhà lấy từ hợp đồng lưu trú; gợi ý nới điều kiện |
| **Đồ cũ quanh bạn & điểm hẹn an toàn** (bổ sung 03/12) | Tìm món trong bán kính 1/2/5 km, tính từ tòa KTX đã xác nhận hoặc vị trí hiện tại (không lưu); khoảng cách làm tròn, không lộ tọa độ người bán. Gợi ý 3 điểm hẹn trong khuôn viên công bằng quãng đường cho hai bên, ưu tiên nơi đang mở, có bảo vệ/camera; “Hẹn ở đây” mở chat với lời nhắn soạn sẵn. Ban quản lý chỉnh tọa độ tòa và điểm hẹn |
| **Trợ lý trả giá AI** (bổ sung 03/12) | Khoảng giá hợp lý tính từ các món tương tự trên sàn (quy đổi theo tình trạng, ưu tiên giá đã bán); người mua nhận mức mở lời, mức tối đa, điều kiện chốt nhanh (cùng tòa KTX tự qua lấy, trả ngay, chốt 24h) và lời nhắn soạn sẵn (Gemini viết lại, giữ nguyên số tiền); người bán nhận giá gợi ý khi đăng tin |

**Công nghệ:** Next.js 16 + React 19 (giao diện) · PHP 8.3 MVC (API) · MariaDB/MySQL · Gemini · Pusher. Có 4 vai trò: sinh viên, ban quản lý KTX, nhân viên kỹ thuật, quản trị viên.

## 2. Tiến độ theo tuần

| Tuần | Thời gian | Nội dung chính | Báo cáo |
|---|---|---|---|
| 1 | 11/10 – 18/10 | Xác định đề tài, rà soát công nghệ, chuyển FE/BE sang công nghệ mới, lập kế hoạch | [Tuần 1](./bao-cao-tuan/BAO_CAO_TUAN_1.md) |
| 2 | 19/10 – 25/10 | Tiếp tục chuyển đổi FE/BE, bổ sung dữ liệu, phân công, tìm hiểu mô hình embedding | [Tuần 2](./bao-cao-tuan/BAO_CAO_TUAN_2.md) |
| 3 | 26/10 – 01/11 | Thiết kế REQUEST – OFFER, môi trường Python/FastAPI, so sánh thời gian và chi phí các mô hình | [Tuần 3](./bao-cao-tuan/BAO_CAO_TUAN_3.md) |
| 4 | 02/11 – 08/11 | Giao diện và kiểm thử lần 1 cho REQUEST – OFFER; mở rộng sang quản lý KTX | [Tuần 4](./bao-cao-tuan/BAO_CAO_TUAN_4.md) |
| 5 | 09/11 – 15/11 | Quản lý phí, hóa đơn, thông tin chung; AI matching baseline; kiểm thử API | [Tuần 5](./bao-cao-tuan/BAO_CAO_TUAN_5.md) |
| 6 | 16/11 – 22/11 | Đổi tên đề tài theo góp ý GVHD; kiểm thử trên CSDL thật, sửa 7 lỗi; tích hợp tìm kiếm AI thật; dữ liệu thử nghiệm; gộp giao diện mới | [Tổng hợp tuần 1–6](./bao-cao-tuan/TONG_HOP_TUAN_1-6_11-10_DEN_19-11.md) (*báo cáo tuần 6 nhóm lưu riêng*) |
| 7 | 23/11 – 29/11 | Đánh giá AI trên hệ thống thật; rà soát bảo mật, hiệu năng; chat thời gian thực; đánh giá người bán, báo cáo vi phạm; kiểm thử toàn hệ thống; nháp báo cáo đồ án | [Tuần 7](./bao-cao-tuan/BAO_CAO_TUAN_7.md) |
| 8 – 12 | 30/11 – 03/01 | Đánh giá giữa kỳ; hoàn thiện báo cáo đồ án (Chương 2 cần bổ sung); tập dượt demo; nộp và bảo vệ | — |

## 3. Kết quả chính

**Mô-đun AI** (tập kiểm tra, ngưỡng chọn trên tập dev — [chi tiết](./bao-cao-ky-thuat/BAO_CAO_BENCHMARK_W8.md)):

| Chỉ số | Kết quả |
|---|---|
| Cấu hình đang chạy (Gemini + BM25 + ảnh) | Overall **0,82**, nDCG@5 **0,95**, MRR **0,96** |
| So với cách cũ (băm đặc trưng) | +0,34, KTC 95% [+0,12; +0,58] — có ý nghĩa thống kê |
| Đóng góp của BM25 | +0,12, KTC 95% [+0,01; +0,27] — có ý nghĩa thống kê |
| Đóng góp của kênh ảnh | +0,03 — mới là bằng chứng sơ bộ (chỉ 6 yêu cầu có ảnh) |
| Tốc độ | nhúng truy vấn ~0,8 s; xếp hạng 111 tin ~1,6 ms; SQL mỗi lượt tìm 191 → 3 câu |

**Chất lượng phần mềm** ([kiểm thử](./bao-cao-ky-thuat/BAO_CAO_KIEM_THU_W10.md), [bảo mật](./bao-cao-ky-thuat/BAO_CAO_HARDENING_W9.md)):

| Hạng mục | Kết quả |
|---|---|
| Kiểm thử API đầu – cuối (14 nhóm, từ khách đến admin, bảo mật, kiểm duyệt ảnh, bán kính & điểm hẹn) | **380/380** (6 vòng chạy lại ngày 03/12, gồm 3 bước kiểm tra phân trang danh sách) |
| Kịch bản trình duyệt (45 trang × 4 vai trò, màn hình 390px, XSS, trợ lý trả giá, bán kính & điểm hẹn, nút "Xem thêm") | **43/43** |
| PHPUnit / Vitest | **130/130** / **57/57** |
| Chat thời gian thực | tin đến sau ~0,6–0,7 s, kênh private theo người dùng |
| Báo cáo QA của Trân 03/12 | 25 mục: 22 lỗi đã sửa, 1 không phải lỗi, 2 cần nhóm quyết định; tìm thêm 6 lỗi, đã sửa ([phản hồi](./bao-cao-ky-thuat/PHAN_HOI_QA_03-12.md)) |
| Lỗi tìm thấy khi kiểm thử W10–11 | 8, đã sửa hết; đáng chú ý: chốt giá chat không kiểm tra hội thoại (lỗ hổng quyền), đặt mua bỏ qua giá đã thỏa thuận |

**Dữ liệu demo:** 26 tài khoản, 111 tin đăng (73 tin có ảnh giấy phép tự do), dữ liệu KTX đủ trạng thái (12 hóa đơn, 6 phiếu sửa chữa, 3 ki-ốt, hồ sơ chờ duyệt, giường trống).

## 4. Sản phẩm bàn giao

| Bàn giao | Vị trí |
|---|---|
| Mã nguồn | nhánh `main` (commit `328dd1e`) |
| Hướng dẫn cài đặt và chạy | [huong-dan/HUONG_DAN_CHAY.md](./huong-dan/HUONG_DAN_CHAY.md) |
| Kịch bản demo bảo vệ (12–15 phút) | [huong-dan/KICH_BAN_DEMO.md](./huong-dan/KICH_BAN_DEMO.md) |
| Bản nháp báo cáo đồ án (.docx/.pdf, 45 trang, theo mẫu [4]) | thư mục `BAO_CAO_W10-11` của nhóm (ngoài repo) |
| Biểu mẫu: phiếu đăng ký, phiếu theo dõi tiến độ (đã cập nhật tuần 6–7) | thư mục `Bieu mau Do an Chuyen nganh` của nhóm (ngoài repo) |

## 5. Việc còn lại

- [ ] Bổ sung Chương 2 báo cáo đồ án (hiện ~11 trang, mẫu yêu cầu 15–25); viết bằng lời của nhóm để giữ tỷ lệ trùng lặp < 20%.
- [ ] GVHD đánh giá giữa kỳ (tuần 8) trên phiếu theo dõi tiến độ.
- [ ] Trân rà soát code mới trên `main`.
- [ ] Tập dượt demo theo kịch bản; khôi phục CSDL demo từ bản chuẩn trước buổi bảo vệ.
- [ ] Đổi mật khẩu mặc định của các tài khoản mẫu trên CSDL cài thật.

## 6. Tài liệu gốc

Xem [mục lục tài liệu](./README.md).
