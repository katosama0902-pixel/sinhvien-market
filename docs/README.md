# Mục lục tài liệu

Bắt đầu từ **[TONG_HOP_DO_AN.md](./TONG_HOP_DO_AN.md)**: một trang tóm tắt toàn bộ đồ án, tiến độ, kết quả và việc còn lại.

## Báo cáo tiến độ theo tuần — [`bao-cao-tuan/`](./bao-cao-tuan/)

| Tài liệu | Nội dung |
|---|---|
| [BAO_CAO_TUAN_1.md](./bao-cao-tuan/BAO_CAO_TUAN_1.md) … [BAO_CAO_TUAN_5.md](./bao-cao-tuan/BAO_CAO_TUAN_5.md) | Tuần 1–5 (11/10 – 15/11/2026) |
| [TONG_HOP_TUAN_1-6_11-10_DEN_19-11.md](./bao-cao-tuan/TONG_HOP_TUAN_1-6_11-10_DEN_19-11.md) | Tổng hợp chi tiết giai đoạn 11/10 – 19/11 (Git, kiến trúc, rủi ro) |
| [BAO_CAO_TUAN_7.md](./bao-cao-tuan/BAO_CAO_TUAN_7.md) | Tuần 7 (23/11 – 29/11/2026) |

Báo cáo tuần 6 do nhóm lưu riêng, không nằm trong repo.

## Báo cáo kỹ thuật — [`bao-cao-ky-thuat/`](./bao-cao-ky-thuat/)

| Tài liệu | Nội dung |
|---|---|
| [BAO_CAO_BENCHMARK_W8.md](./bao-cao-ky-thuat/BAO_CAO_BENCHMARK_W8.md) | Đánh giá AI ghép nối trên hệ thống thật: dev/test, 6 biến thể, khoảng tin cậy. **Số liệu chính thức** |
| [BAO_CAO_HARDENING_W9.md](./bao-cao-ky-thuat/BAO_CAO_HARDENING_W9.md) | Rà soát bảo mật, hiệu năng, CI |
| [BAO_CAO_KIEM_THU_W10.md](./bao-cao-ky-thuat/BAO_CAO_KIEM_THU_W10.md) | Kiểm thử toàn hệ thống (260 API + 25 kịch bản giao diện), 8 lỗi đã sửa |
| [BAO_CAO_KIEM_DUYET_ANH.md](./bao-cao-ky-thuat/BAO_CAO_KIEM_DUYET_ANH.md) | Kiểm duyệt ảnh tin đăng: Gemini xem ảnh + sàng lọc vector, hiệu chỉnh ngưỡng (0/73 nhầm, 10/10 bắt được) |
| [NGUYEN_MAU_SO_SANH_EMBEDDING.md](./bao-cao-ky-thuat/NGUYEN_MAU_SO_SANH_EMBEDDING.md) | So sánh Gemini và Jina-CLIP trên **nguyên mẫu Python** (tuần 3–5). Đã được thay bằng benchmark W8; giữ lại làm lịch sử |

## Hướng dẫn — [`huong-dan/`](./huong-dan/)

| Tài liệu | Nội dung |
|---|---|
| [HUONG_DAN_CHAY.md](./huong-dan/HUONG_DAN_CHAY.md) | Cài đặt và chạy local, dữ liệu demo, kiểm thử, lỗi thường gặp |
| [KICH_BAN_DEMO.md](./huong-dan/KICH_BAN_DEMO.md) | Kịch bản demo bảo vệ 12–15 phút |
| [DEMO_DOCKER.md](./huong-dan/DEMO_DOCKER.md) | Chạy demo bằng Docker |

## Thiết kế phân hệ KTX — [`ktx-thiet-ke/`](./ktx-thiet-ke/)

Ghi chú kỹ thuật khi xây dựng phân hệ KTX, theo thứ tự triển khai. Tên cũ có chữ "Week 9–12 / 13–16": đó là **giai đoạn của lộ trình KTX**, không phải tuần đồ án.

| Tài liệu | Nội dung |
|---|---|
| [1_NEN_TANG_KTX.md](./ktx-thiet-ke/1_NEN_TANG_KTX.md) | Quyết định kiến trúc, quy trình MVP, ma trận phân quyền, ERD, hợp đồng API |
| [2_TAI_CHINH_THONG_BAO_MATCHING.md](./ktx-thiet-ke/2_TAI_CHINH_THONG_BAO_MATCHING.md) | Tài chính, thông báo, matching baseline |
| [3_TRO_LY_CUC_BO_VAN_HANH.md](./ktx-thiet-ke/3_TRO_LY_CUC_BO_VAN_HANH.md) | Phân loại sửa chữa, trợ lý nội quy, dashboard; kiểm thử, dữ liệu demo, Docker |

## Lưu trữ đồ án cơ sở (03–05/2026) — [`luu-tru-do-an-co-so/`](./luu-tru-do-an-co-so/)

Không thuộc đồ án chuyên ngành; giữ lại để tra cứu.

- [BAO_CAO_TUAN_DO_AN_CO_SO.md](./luu-tru-do-an-co-so/BAO_CAO_TUAN_DO_AN_CO_SO.md): báo cáo tuần đồ án cơ sở
- [GHI_CHU_SUA_LOI_DO_AN_CO_SO.md](./luu-tru-do-an-co-so/GHI_CHU_SUA_LOI_DO_AN_CO_SO.md): ghi chú sửa lỗi đồ án cơ sở

## Tài liệu khác (giữ nguyên vị trí)

- Đặc tả giao diện và API của frontend: [`sinhvien-market-next/docs/`](../sinhvien-market-next/docs/) (AUTH, ADMIN, AI matching)
- Bộ dữ liệu đánh giá AI: [`database/demo/marketplace/README.md`](../database/demo/marketplace/README.md)
- Kiểm thử thủ công nhanh: [`scripts/qa/README.md`](../scripts/qa/README.md)
