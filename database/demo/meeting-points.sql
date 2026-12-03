-- Demo data for "giao dịch theo bán kính & điểm hẹn an toàn".
-- Coordinates are ILLUSTRATIVE (a compact campus around 10.850, 106.780); the dorm
-- manager replaces them with real ones on /admin/residence/meeting-points.
-- Requires migration 20261203_campus_meeting_points.sql. Idempotent.
--   mysql -u root sinhvien_market < database/demo/meeting-points.sql

SET NAMES utf8mb4;

UPDATE residence_buildings SET latitude = 10.851000, longitude = 106.779000 WHERE code = 'KTX-A' AND latitude IS NULL;
UPDATE residence_buildings SET latitude = 10.849000, longitude = 106.781200 WHERE code = 'KTX-B' AND latitude IS NULL;

INSERT INTO campus_meeting_points (name, kind, latitude, longitude, open_time, close_time, has_camera, has_guard, note)
SELECT p.name, p.kind, p.lat, p.lng, p.open_t, p.close_t, p.cam, p.guard, p.note
FROM (
    SELECT 'Thư viện trung tâm – sảnh tầng 1' AS name, 'library' AS kind, 10.850000 AS lat, 106.780000 AS lng,
           '07:00:00' AS open_t, '21:00:00' AS close_t, 1 AS cam, 1 AS guard,
           'Sảnh có camera và bảo vệ; ghế chờ cạnh quầy mượn sách.' AS note
    UNION ALL SELECT 'Căng tin khu A', 'canteen', 10.851400, 106.778200, '06:30:00', '20:00:00', 1, 0,
           'Đông người giờ ăn trưa và tối; có camera ở quầy thu ngân.'
    UNION ALL SELECT 'Cổng bảo vệ chính', 'gate', 10.847800, 106.779500, NULL, NULL, 1, 1,
           'Trực 24/7; phù hợp hẹn buổi tối.'
    UNION ALL SELECT 'Sảnh nhà học B', 'hall', 10.849500, 106.782500, '06:00:00', '22:00:00', 1, 0,
           'Sảnh rộng, nhiều sinh viên qua lại giữa các ca học.'
    UNION ALL SELECT 'Sân nhà thi đấu', 'other', 10.853000, 106.783000, '06:00:00', '21:00:00', 0, 0,
           'Thoáng nhưng vắng ngoài giờ tập; nên hẹn ban ngày.'
) AS p
WHERE NOT EXISTS (SELECT 1 FROM campus_meeting_points m WHERE m.name = p.name);
