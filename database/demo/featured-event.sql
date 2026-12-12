-- Demo special event for the banner and the announcements page ("School Fest").
-- Sample content written for this project. Dates are relative to the day it is loaded,
-- so the demo always shows an upcoming event. Requires migration 20261213_featured_events.
--   mysql -u root sinhvien_market < database/demo/featured-event.sql

SET NAMES utf8mb4;

INSERT INTO residence_notices
    (notice_type, title, body, audience, starts_at, ends_at, event_at, location, status, is_featured, created_by)
SELECT 'event', 'School Fest 2026 – Đêm hội sinh viên KTX',
       'Đêm hội cuối năm dành cho toàn thể sinh viên: sân khấu âm nhạc của các CLB, gian hàng ẩm thực, khu trò chơi dân gian và phiên chợ đồ cũ SinhVienMarket (mang đồ cũ đến trao đổi, quyên góp). '
       'Sinh viên vào cửa miễn phí bằng thẻ sinh viên hoặc thẻ cư trú. Sự kiện tuân thủ nội quy KTX: không mang rượu bia, không hút thuốc trong khuôn viên, kết thúc trước giờ giới nghiêm 23:00.',
       'all',
       NOW() - INTERVAL 1 HOUR,
       TIMESTAMP(CURRENT_DATE + INTERVAL 11 DAY, '23:00:00'),
       TIMESTAMP(CURRENT_DATE + INTERVAL 10 DAY, '18:00:00'),
       'Sân khấu trung tâm KTX', 'published', 1,
       (SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1)
FROM DUAL
WHERE EXISTS (SELECT 1 FROM users WHERE role = 'admin')
  AND NOT EXISTS (SELECT 1 FROM residence_notices WHERE notice_type = 'event' AND title = 'School Fest 2026 – Đêm hội sinh viên KTX');
