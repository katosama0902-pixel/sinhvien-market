-- Dormitory rules (nội quy KTX) for the rules assistant (/residence/assistant) and the
-- announcements page. Each rule ends with its legal basis ("Căn cứ"):
--   * Quy chế công tác HSSV nội trú, Thông tư 27/2011/TT-BGDĐT (Điều 5, 6, 7, 9, 11, 17, 20);
--   * Luật Cư trú 2020; Luật Phòng, chống tác hại của thuốc lá 2012 and Nghị quyết 173/2024/QH15;
--     Luật Phòng, chống tác hại của rượu, bia 2019; Luật PCCC và CNCH 2024 (55/2024/QH15);
--     Nghị định 144/2021/NĐ-CP and 117/2020/NĐ-CP (administrative fines);
--   * hours and visitor rules modelled on the KTX ĐHQG-HCM rules (curfew 23:00, no cooking
--     in rooms, no visitors inside rooms).
-- Times, fees and quotas are this project's sample values: each dorm sets its own.
--
-- Re-runnable: a rule is updated when one with the same title exists, inserted otherwise
-- (author = the first admin). Rules archived by managers stay archived.
--   mysql -u root sinhvien_market < database/demo/dorm-rules.sql

SET NAMES utf8mb4;

-- "Nuôi thú cưng và rượu bia" was split into "Nuôi thú cưng" and "Rượu bia".
UPDATE residence_notices SET status = 'archived'
WHERE notice_type = 'rule' AND title = 'Nuôi thú cưng và rượu bia' AND status = 'published';

-- Quyền của sinh viên nội trú
UPDATE residence_notices SET body = 'Sinh viên nội trú được: (1) tôn trọng, đối xử bình đẳng; được ở và sử dụng trang thiết bị trong KTX theo hợp đồng nội trú đã ký; (2) tham gia các hoạt động văn hóa, văn nghệ, thể thao do nhà trường và KTX tổ chức; (3) bảo đảm an ninh, trật tự, an toàn và vệ sinh môi trường trong khu nội trú; (4) kiến nghị, đề đạt nguyện vọng và khiếu nại với Ban quản lý KTX hoặc nhà trường về quyền, lợi ích chính đáng. Phản ánh có thể gửi ngay trên ứng dụng, mục Dịch vụ KTX.
Căn cứ: Điều 5 Quy chế công tác HSSV nội trú ban hành kèm Thông tư 27/2011/TT-BGDĐT.'
WHERE notice_type = 'rule' AND title = 'Quyền của sinh viên nội trú';
INSERT INTO residence_notices (notice_type, title, body, audience, status, created_by)
SELECT 'rule', 'Quyền của sinh viên nội trú', 'Sinh viên nội trú được: (1) tôn trọng, đối xử bình đẳng; được ở và sử dụng trang thiết bị trong KTX theo hợp đồng nội trú đã ký; (2) tham gia các hoạt động văn hóa, văn nghệ, thể thao do nhà trường và KTX tổ chức; (3) bảo đảm an ninh, trật tự, an toàn và vệ sinh môi trường trong khu nội trú; (4) kiến nghị, đề đạt nguyện vọng và khiếu nại với Ban quản lý KTX hoặc nhà trường về quyền, lợi ích chính đáng. Phản ánh có thể gửi ngay trên ứng dụng, mục Dịch vụ KTX.
Căn cứ: Điều 5 Quy chế công tác HSSV nội trú ban hành kèm Thông tư 27/2011/TT-BGDĐT.', 'all', 'published', (SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1)
FROM DUAL
WHERE EXISTS (SELECT 1 FROM users WHERE role = 'admin')
  AND NOT EXISTS (SELECT 1 FROM residence_notices WHERE notice_type = 'rule' AND title = 'Quyền của sinh viên nội trú');

-- Nghĩa vụ của sinh viên nội trú
UPDATE residence_notices SET body = '(1) Đăng ký tạm trú theo Luật Cư trú; vắng mặt khỏi KTX quá 1 ngày phải báo Ban quản lý. (2) Chấp hành quy định về tiếp khách, giờ tự học, sinh hoạt; không làm ảnh hưởng đến sinh viên khác; giữ nếp sống văn minh. (3) Tiết kiệm điện, nước; phòng chống cháy nổ; giữ gìn tài sản chung. (4) Nộp đủ và đúng hạn phí nội trú theo hợp đồng. (5) Bồi thường khi làm hư hỏng, mất mát tài sản của KTX. (6) Kịp thời phản ánh hành vi vi phạm nội quy. (7) Tham gia phòng chống ma túy, tội phạm và tệ nạn xã hội.
Căn cứ: Điều 6 Quy chế công tác HSSV nội trú ban hành kèm Thông tư 27/2011/TT-BGDĐT.'
WHERE notice_type = 'rule' AND title = 'Nghĩa vụ của sinh viên nội trú';
INSERT INTO residence_notices (notice_type, title, body, audience, status, created_by)
SELECT 'rule', 'Nghĩa vụ của sinh viên nội trú', '(1) Đăng ký tạm trú theo Luật Cư trú; vắng mặt khỏi KTX quá 1 ngày phải báo Ban quản lý. (2) Chấp hành quy định về tiếp khách, giờ tự học, sinh hoạt; không làm ảnh hưởng đến sinh viên khác; giữ nếp sống văn minh. (3) Tiết kiệm điện, nước; phòng chống cháy nổ; giữ gìn tài sản chung. (4) Nộp đủ và đúng hạn phí nội trú theo hợp đồng. (5) Bồi thường khi làm hư hỏng, mất mát tài sản của KTX. (6) Kịp thời phản ánh hành vi vi phạm nội quy. (7) Tham gia phòng chống ma túy, tội phạm và tệ nạn xã hội.
Căn cứ: Điều 6 Quy chế công tác HSSV nội trú ban hành kèm Thông tư 27/2011/TT-BGDĐT.', 'all', 'published', (SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1)
FROM DUAL
WHERE EXISTS (SELECT 1 FROM users WHERE role = 'admin')
  AND NOT EXISTS (SELECT 1 FROM residence_notices WHERE notice_type = 'rule' AND title = 'Nghĩa vụ của sinh viên nội trú');

-- Các hành vi bị nghiêm cấm trong KTX
UPDATE residence_notices SET body = '(1) Cải tạo phòng; tự ý thay đổi, di chuyển trang thiết bị; viết, vẽ, che chắn làm mất mỹ quan; gây mất trật tự, an ninh, vệ sinh. (2) Chuyển nhượng hoặc cho thuê lại chỗ ở, hợp đồng nội trú; để người khác ở thay. (3) Tự ý đưa người lạ vào phòng ở khi chưa được Ban quản lý cho phép. (4) Sản xuất, tàng trữ, sử dụng, mua bán, vận chuyển, phát tán vũ khí, chất gây cháy, gây nổ, hóa chất độc hại, ma túy; tài liệu, phim ảnh phản động, đồi trụy; tổ chức hoặc tham gia đánh bạc, mại dâm dưới mọi hình thức. (5) Truyền bá mê tín dị đoan, hoạt động tôn giáo trong khu nội trú. Các mặt hàng cấm này cũng bị chặn khi đăng bán trên chợ SinhVienMarket.
Căn cứ: Điều 7 Quy chế công tác HSSV nội trú ban hành kèm Thông tư 27/2011/TT-BGDĐT; Nghị định 144/2021/NĐ-CP (xử phạt vi phạm hành chính về an ninh, trật tự, an toàn xã hội, phòng chống tệ nạn xã hội).'
WHERE notice_type = 'rule' AND title = 'Các hành vi bị nghiêm cấm trong KTX';
INSERT INTO residence_notices (notice_type, title, body, audience, status, created_by)
SELECT 'rule', 'Các hành vi bị nghiêm cấm trong KTX', '(1) Cải tạo phòng; tự ý thay đổi, di chuyển trang thiết bị; viết, vẽ, che chắn làm mất mỹ quan; gây mất trật tự, an ninh, vệ sinh. (2) Chuyển nhượng hoặc cho thuê lại chỗ ở, hợp đồng nội trú; để người khác ở thay. (3) Tự ý đưa người lạ vào phòng ở khi chưa được Ban quản lý cho phép. (4) Sản xuất, tàng trữ, sử dụng, mua bán, vận chuyển, phát tán vũ khí, chất gây cháy, gây nổ, hóa chất độc hại, ma túy; tài liệu, phim ảnh phản động, đồi trụy; tổ chức hoặc tham gia đánh bạc, mại dâm dưới mọi hình thức. (5) Truyền bá mê tín dị đoan, hoạt động tôn giáo trong khu nội trú. Các mặt hàng cấm này cũng bị chặn khi đăng bán trên chợ SinhVienMarket.
Căn cứ: Điều 7 Quy chế công tác HSSV nội trú ban hành kèm Thông tư 27/2011/TT-BGDĐT; Nghị định 144/2021/NĐ-CP (xử phạt vi phạm hành chính về an ninh, trật tự, an toàn xã hội, phòng chống tệ nạn xã hội).', 'all', 'published', (SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1)
FROM DUAL
WHERE EXISTS (SELECT 1 FROM users WHERE role = 'admin')
  AND NOT EXISTS (SELECT 1 FROM residence_notices WHERE notice_type = 'rule' AND title = 'Các hành vi bị nghiêm cấm trong KTX');

-- Đăng ký tạm trú và vắng mặt
UPDATE residence_notices SET body = 'Ban quản lý làm thủ tục đăng ký tạm trú cho sinh viên với công an phường khi nhận phòng, hoặc hướng dẫn sinh viên tự đăng ký qua Cổng dịch vụ công / ứng dụng VNeID. Sinh viên phải cung cấp đúng thông tin cư trú. Vắng mặt khỏi KTX quá 1 ngày (về quê, thực tập, đi công tác) phải báo Ban quản lý trước, trên ứng dụng hoặc tại văn phòng. Khi trả phòng, Ban quản lý làm thủ tục xóa đăng ký tạm trú.
Căn cứ: Luật Cư trú 2020 (Luật số 68/2020/QH14); Điều 6 khoản 1 và Điều 9 khoản 2 Quy chế công tác HSSV nội trú ban hành kèm Thông tư 27/2011/TT-BGDĐT.'
WHERE notice_type = 'rule' AND title = 'Đăng ký tạm trú và vắng mặt';
INSERT INTO residence_notices (notice_type, title, body, audience, status, created_by)
SELECT 'rule', 'Đăng ký tạm trú và vắng mặt', 'Ban quản lý làm thủ tục đăng ký tạm trú cho sinh viên với công an phường khi nhận phòng, hoặc hướng dẫn sinh viên tự đăng ký qua Cổng dịch vụ công / ứng dụng VNeID. Sinh viên phải cung cấp đúng thông tin cư trú. Vắng mặt khỏi KTX quá 1 ngày (về quê, thực tập, đi công tác) phải báo Ban quản lý trước, trên ứng dụng hoặc tại văn phòng. Khi trả phòng, Ban quản lý làm thủ tục xóa đăng ký tạm trú.
Căn cứ: Luật Cư trú 2020 (Luật số 68/2020/QH14); Điều 6 khoản 1 và Điều 9 khoản 2 Quy chế công tác HSSV nội trú ban hành kèm Thông tư 27/2011/TT-BGDĐT.', 'all', 'published', (SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1)
FROM DUAL
WHERE EXISTS (SELECT 1 FROM users WHERE role = 'admin')
  AND NOT EXISTS (SELECT 1 FROM residence_notices WHERE notice_type = 'rule' AND title = 'Đăng ký tạm trú và vắng mặt');

-- Giờ mở cổng và giờ giới nghiêm
UPDATE residence_notices SET body = 'Cổng KTX mở từ 5:00 đến 23:00 hằng ngày; giờ giới nghiêm là 23:00. Sau 23:00 sinh viên về muộn phải quẹt thẻ cư trú tại cổng bảo vệ, ghi sổ và nêu lý do. Về muộn quá 3 lần trong một tháng bị nhắc nhở bằng văn bản; tái phạm xử lý theo mục "Xử lý vi phạm nội quy".
Căn cứ: Điều 6 khoản 2 Quy chế công tác HSSV nội trú ban hành kèm Thông tư 27/2011/TT-BGDĐT (chấp hành giờ giấc sinh hoạt); tham khảo nội quy KTX ĐHQG-HCM (giờ giới nghiêm 23:00).'
WHERE notice_type = 'rule' AND title = 'Giờ mở cổng và giờ giới nghiêm';
INSERT INTO residence_notices (notice_type, title, body, audience, status, created_by)
SELECT 'rule', 'Giờ mở cổng và giờ giới nghiêm', 'Cổng KTX mở từ 5:00 đến 23:00 hằng ngày; giờ giới nghiêm là 23:00. Sau 23:00 sinh viên về muộn phải quẹt thẻ cư trú tại cổng bảo vệ, ghi sổ và nêu lý do. Về muộn quá 3 lần trong một tháng bị nhắc nhở bằng văn bản; tái phạm xử lý theo mục "Xử lý vi phạm nội quy".
Căn cứ: Điều 6 khoản 2 Quy chế công tác HSSV nội trú ban hành kèm Thông tư 27/2011/TT-BGDĐT (chấp hành giờ giấc sinh hoạt); tham khảo nội quy KTX ĐHQG-HCM (giờ giới nghiêm 23:00).', 'all', 'published', (SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1)
FROM DUAL
WHERE EXISTS (SELECT 1 FROM users WHERE role = 'admin')
  AND NOT EXISTS (SELECT 1 FROM residence_notices WHERE notice_type = 'rule' AND title = 'Giờ mở cổng và giờ giới nghiêm');

-- Giờ yên tĩnh
UPDATE residence_notices SET body = 'Giữ yên tĩnh từ 22:00 đến 6:00 và từ 12:00 đến 13:30. Không mở loa, hát karaoke, chơi nhạc cụ hoặc gây ồn trong các khung giờ này; dùng tai nghe khi xem phim, chơi game. Gây ồn ào, huyên náo từ 22:00 đến 6:00 còn có thể bị phạt cảnh cáo hoặc phạt tiền 500.000–1.000.000 đồng.
Căn cứ: Điều 6 khoản 2 Quy chế công tác HSSV nội trú ban hành kèm Thông tư 27/2011/TT-BGDĐT (không gây ảnh hưởng đến người khác); Điều 8 khoản 1 Nghị định 144/2021/NĐ-CP (bảo đảm sự yên tĩnh chung).'
WHERE notice_type = 'rule' AND title = 'Giờ yên tĩnh';
INSERT INTO residence_notices (notice_type, title, body, audience, status, created_by)
SELECT 'rule', 'Giờ yên tĩnh', 'Giữ yên tĩnh từ 22:00 đến 6:00 và từ 12:00 đến 13:30. Không mở loa, hát karaoke, chơi nhạc cụ hoặc gây ồn trong các khung giờ này; dùng tai nghe khi xem phim, chơi game. Gây ồn ào, huyên náo từ 22:00 đến 6:00 còn có thể bị phạt cảnh cáo hoặc phạt tiền 500.000–1.000.000 đồng.
Căn cứ: Điều 6 khoản 2 Quy chế công tác HSSV nội trú ban hành kèm Thông tư 27/2011/TT-BGDĐT (không gây ảnh hưởng đến người khác); Điều 8 khoản 1 Nghị định 144/2021/NĐ-CP (bảo đảm sự yên tĩnh chung).', 'all', 'published', (SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1)
FROM DUAL
WHERE EXISTS (SELECT 1 FROM users WHERE role = 'admin')
  AND NOT EXISTS (SELECT 1 FROM residence_notices WHERE notice_type = 'rule' AND title = 'Giờ yên tĩnh');

-- Khách đến thăm
UPDATE residence_notices SET body = 'Khách đến thăm đăng ký tại phòng bảo vệ, để lại giấy tờ tùy thân và chỉ được tiếp tại sảnh hoặc khu sinh hoạt chung tầng trệt, từ 7:00 đến 21:00. Không dẫn khách vào phòng ở và không cho khách ngủ lại qua đêm dưới mọi hình thức. Người thân cần ở lại trong trường hợp đặc biệt phải được Ban quản lý đồng ý bằng văn bản.
Căn cứ: Điều 7 khoản 3 và Điều 6 khoản 2 Quy chế công tác HSSV nội trú ban hành kèm Thông tư 27/2011/TT-BGDĐT; tham khảo nội quy KTX ĐHQG-HCM (không dẫn khách vào phòng ở).'
WHERE notice_type = 'rule' AND title = 'Khách đến thăm';
INSERT INTO residence_notices (notice_type, title, body, audience, status, created_by)
SELECT 'rule', 'Khách đến thăm', 'Khách đến thăm đăng ký tại phòng bảo vệ, để lại giấy tờ tùy thân và chỉ được tiếp tại sảnh hoặc khu sinh hoạt chung tầng trệt, từ 7:00 đến 21:00. Không dẫn khách vào phòng ở và không cho khách ngủ lại qua đêm dưới mọi hình thức. Người thân cần ở lại trong trường hợp đặc biệt phải được Ban quản lý đồng ý bằng văn bản.
Căn cứ: Điều 7 khoản 3 và Điều 6 khoản 2 Quy chế công tác HSSV nội trú ban hành kèm Thông tư 27/2011/TT-BGDĐT; tham khảo nội quy KTX ĐHQG-HCM (không dẫn khách vào phòng ở).', 'all', 'published', (SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1)
FROM DUAL
WHERE EXISTS (SELECT 1 FROM users WHERE role = 'admin')
  AND NOT EXISTS (SELECT 1 FROM residence_notices WHERE notice_type = 'rule' AND title = 'Khách đến thăm');

-- Nấu ăn và sử dụng thiết bị điện
UPDATE residence_notices SET body = 'Không nấu ăn trong phòng ở; nấu tại bếp chung hoặc khu tự nấu của mỗi tầng. Trong phòng chỉ dùng ấm siêu tốc dưới 1.000W để đun nước, quạt, đèn học và sạc thiết bị cá nhân. Cấm bếp gas mini, bếp điện, bếp từ, nồi lẩu, lò nướng, bàn ủi công suất lớn và câu nối điện tùy tiện. Rút phích cắm các thiết bị khi ra khỏi phòng.
Căn cứ: Điều 11 khoản 5 Quy chế công tác HSSV nội trú ban hành kèm Thông tư 27/2011/TT-BGDĐT (khu tự nấu ăn chung); Điều 6 khoản 3 (phòng chống cháy nổ); Luật Phòng cháy, chữa cháy và cứu nạn, cứu hộ 2024; tham khảo nội quy KTX ĐHQG-HCM (cấm nấu ăn trong phòng).'
WHERE notice_type = 'rule' AND title = 'Nấu ăn và sử dụng thiết bị điện';
INSERT INTO residence_notices (notice_type, title, body, audience, status, created_by)
SELECT 'rule', 'Nấu ăn và sử dụng thiết bị điện', 'Không nấu ăn trong phòng ở; nấu tại bếp chung hoặc khu tự nấu của mỗi tầng. Trong phòng chỉ dùng ấm siêu tốc dưới 1.000W để đun nước, quạt, đèn học và sạc thiết bị cá nhân. Cấm bếp gas mini, bếp điện, bếp từ, nồi lẩu, lò nướng, bàn ủi công suất lớn và câu nối điện tùy tiện. Rút phích cắm các thiết bị khi ra khỏi phòng.
Căn cứ: Điều 11 khoản 5 Quy chế công tác HSSV nội trú ban hành kèm Thông tư 27/2011/TT-BGDĐT (khu tự nấu ăn chung); Điều 6 khoản 3 (phòng chống cháy nổ); Luật Phòng cháy, chữa cháy và cứu nạn, cứu hộ 2024; tham khảo nội quy KTX ĐHQG-HCM (cấm nấu ăn trong phòng).', 'all', 'published', (SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1)
FROM DUAL
WHERE EXISTS (SELECT 1 FROM users WHERE role = 'admin')
  AND NOT EXISTS (SELECT 1 FROM residence_notices WHERE notice_type = 'rule' AND title = 'Nấu ăn và sử dụng thiết bị điện');

-- Tiền điện, nước và wifi
UPDATE residence_notices SET body = 'Mỗi phòng được miễn phí 4 khối nước và 60 số điện mỗi tháng; phần vượt tính theo đồng hồ riêng của phòng và chia đều cho các thành viên. Wifi miễn phí, mỗi sinh viên đăng nhập bằng mã số sinh viên, tối đa 2 thiết bị. Hóa đơn được gửi trên ứng dụng trước ngày 5 hằng tháng.
Căn cứ: Điều 6 khoản 3 Quy chế công tác HSSV nội trú ban hành kèm Thông tư 27/2011/TT-BGDĐT (tiết kiệm điện, nước); hợp đồng nội trú.'
WHERE notice_type = 'rule' AND title = 'Tiền điện, nước và wifi';
INSERT INTO residence_notices (notice_type, title, body, audience, status, created_by)
SELECT 'rule', 'Tiền điện, nước và wifi', 'Mỗi phòng được miễn phí 4 khối nước và 60 số điện mỗi tháng; phần vượt tính theo đồng hồ riêng của phòng và chia đều cho các thành viên. Wifi miễn phí, mỗi sinh viên đăng nhập bằng mã số sinh viên, tối đa 2 thiết bị. Hóa đơn được gửi trên ứng dụng trước ngày 5 hằng tháng.
Căn cứ: Điều 6 khoản 3 Quy chế công tác HSSV nội trú ban hành kèm Thông tư 27/2011/TT-BGDĐT (tiết kiệm điện, nước); hợp đồng nội trú.', 'all', 'published', (SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1)
FROM DUAL
WHERE EXISTS (SELECT 1 FROM users WHERE role = 'admin')
  AND NOT EXISTS (SELECT 1 FROM residence_notices WHERE notice_type = 'rule' AND title = 'Tiền điện, nước và wifi');

-- Đóng phí lưu trú
UPDATE residence_notices SET body = 'Phí lưu trú đóng theo học kỳ, hạn chót là ngày 15 của tháng đầu học kỳ, qua chuyển khoản hoặc tại văn phòng Ban quản lý. Trễ hạn quá 15 ngày sẽ bị tạm khóa thẻ ra vào cho đến khi hoàn tất. Sinh viên có hoàn cảnh khó khăn có thể làm đơn xin gia hạn.
Căn cứ: Điều 6 khoản 4 Quy chế công tác HSSV nội trú ban hành kèm Thông tư 27/2011/TT-BGDĐT (nộp đủ, đúng hạn phí nội trú theo hợp đồng).'
WHERE notice_type = 'rule' AND title = 'Đóng phí lưu trú';
INSERT INTO residence_notices (notice_type, title, body, audience, status, created_by)
SELECT 'rule', 'Đóng phí lưu trú', 'Phí lưu trú đóng theo học kỳ, hạn chót là ngày 15 của tháng đầu học kỳ, qua chuyển khoản hoặc tại văn phòng Ban quản lý. Trễ hạn quá 15 ngày sẽ bị tạm khóa thẻ ra vào cho đến khi hoàn tất. Sinh viên có hoàn cảnh khó khăn có thể làm đơn xin gia hạn.
Căn cứ: Điều 6 khoản 4 Quy chế công tác HSSV nội trú ban hành kèm Thông tư 27/2011/TT-BGDĐT (nộp đủ, đúng hạn phí nội trú theo hợp đồng).', 'all', 'published', (SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1)
FROM DUAL
WHERE EXISTS (SELECT 1 FROM users WHERE role = 'admin')
  AND NOT EXISTS (SELECT 1 FROM residence_notices WHERE notice_type = 'rule' AND title = 'Đóng phí lưu trú');

-- Vệ sinh phòng ở và khu chung
UPDATE residence_notices SET body = 'Các thành viên trong phòng tự phân công trực nhật hằng ngày. Rác phải phân loại và bỏ đúng nơi quy định trước 20:00. Không phơi quần áo ở hành lang hay cửa sổ mặt tiền, chỉ phơi tại sân phơi. Ban quản lý kiểm tra vệ sinh vào thứ Bảy đầu tiên của mỗi tháng.
Căn cứ: Điều 6 khoản 2 và Điều 7 khoản 1 Quy chế công tác HSSV nội trú ban hành kèm Thông tư 27/2011/TT-BGDĐT (giữ vệ sinh, mỹ quan khu nội trú).'
WHERE notice_type = 'rule' AND title = 'Vệ sinh phòng ở và khu chung';
INSERT INTO residence_notices (notice_type, title, body, audience, status, created_by)
SELECT 'rule', 'Vệ sinh phòng ở và khu chung', 'Các thành viên trong phòng tự phân công trực nhật hằng ngày. Rác phải phân loại và bỏ đúng nơi quy định trước 20:00. Không phơi quần áo ở hành lang hay cửa sổ mặt tiền, chỉ phơi tại sân phơi. Ban quản lý kiểm tra vệ sinh vào thứ Bảy đầu tiên của mỗi tháng.
Căn cứ: Điều 6 khoản 2 và Điều 7 khoản 1 Quy chế công tác HSSV nội trú ban hành kèm Thông tư 27/2011/TT-BGDĐT (giữ vệ sinh, mỹ quan khu nội trú).', 'all', 'published', (SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1)
FROM DUAL
WHERE EXISTS (SELECT 1 FROM users WHERE role = 'admin')
  AND NOT EXISTS (SELECT 1 FROM residence_notices WHERE notice_type = 'rule' AND title = 'Vệ sinh phòng ở và khu chung');

-- Phòng cháy chữa cháy và an toàn
UPDATE residence_notices SET body = 'Không đốt nến, nhang, vàng mã trong KTX. Không câu, nối điện tùy tiện hoặc dùng ổ cắm kém chất lượng. Không để xe, đồ đạc chắn lối thoát hiểm; không tự ý di chuyển bình chữa cháy. Khi nghe chuông báo cháy, di chuyển theo biển chỉ dẫn xuống sân tập trung. Sinh viên tham gia buổi hướng dẫn PCCC đầu năm học.
Căn cứ: Luật Phòng cháy, chữa cháy và cứu nạn, cứu hộ 2024 (Luật số 55/2024/QH15, hiệu lực từ 01/7/2025); Điều 6 khoản 3 và Điều 7 khoản 4 Quy chế công tác HSSV nội trú ban hành kèm Thông tư 27/2011/TT-BGDĐT.'
WHERE notice_type = 'rule' AND title = 'Phòng cháy chữa cháy và an toàn';
INSERT INTO residence_notices (notice_type, title, body, audience, status, created_by)
SELECT 'rule', 'Phòng cháy chữa cháy và an toàn', 'Không đốt nến, nhang, vàng mã trong KTX. Không câu, nối điện tùy tiện hoặc dùng ổ cắm kém chất lượng. Không để xe, đồ đạc chắn lối thoát hiểm; không tự ý di chuyển bình chữa cháy. Khi nghe chuông báo cháy, di chuyển theo biển chỉ dẫn xuống sân tập trung. Sinh viên tham gia buổi hướng dẫn PCCC đầu năm học.
Căn cứ: Luật Phòng cháy, chữa cháy và cứu nạn, cứu hộ 2024 (Luật số 55/2024/QH15, hiệu lực từ 01/7/2025); Điều 6 khoản 3 và Điều 7 khoản 4 Quy chế công tác HSSV nội trú ban hành kèm Thông tư 27/2011/TT-BGDĐT.', 'all', 'published', (SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1)
FROM DUAL
WHERE EXISTS (SELECT 1 FROM users WHERE role = 'admin')
  AND NOT EXISTS (SELECT 1 FROM residence_notices WHERE notice_type = 'rule' AND title = 'Phòng cháy chữa cháy và an toàn');

-- Hút thuốc lá và thuốc lá điện tử
UPDATE residence_notices SET body = 'Không hút thuốc lá trong phòng ở, hành lang, cầu thang và mọi khu vực trong nhà của KTX. Cấm sử dụng, tàng trữ, mua bán thuốc lá điện tử, thuốc lá nung nóng dưới mọi hình thức. Hút thuốc tại nơi cấm có thể bị phạt hành chính, ngoài việc xử lý theo nội quy.
Căn cứ: Luật Phòng, chống tác hại của thuốc lá 2012 (Điều 11: trường cao đẳng, đại học là nơi cấm hút thuốc hoàn toàn trong nhà); Nghị quyết 173/2024/QH15 của Quốc hội (cấm thuốc lá điện tử, thuốc lá nung nóng từ năm 2025); Điều 25 Nghị định 117/2020/NĐ-CP (xử phạt hút thuốc tại nơi cấm).'
WHERE notice_type = 'rule' AND title = 'Hút thuốc lá và thuốc lá điện tử';
INSERT INTO residence_notices (notice_type, title, body, audience, status, created_by)
SELECT 'rule', 'Hút thuốc lá và thuốc lá điện tử', 'Không hút thuốc lá trong phòng ở, hành lang, cầu thang và mọi khu vực trong nhà của KTX. Cấm sử dụng, tàng trữ, mua bán thuốc lá điện tử, thuốc lá nung nóng dưới mọi hình thức. Hút thuốc tại nơi cấm có thể bị phạt hành chính, ngoài việc xử lý theo nội quy.
Căn cứ: Luật Phòng, chống tác hại của thuốc lá 2012 (Điều 11: trường cao đẳng, đại học là nơi cấm hút thuốc hoàn toàn trong nhà); Nghị quyết 173/2024/QH15 của Quốc hội (cấm thuốc lá điện tử, thuốc lá nung nóng từ năm 2025); Điều 25 Nghị định 117/2020/NĐ-CP (xử phạt hút thuốc tại nơi cấm).', 'all', 'published', (SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1)
FROM DUAL
WHERE EXISTS (SELECT 1 FROM users WHERE role = 'admin')
  AND NOT EXISTS (SELECT 1 FROM residence_notices WHERE notice_type = 'rule' AND title = 'Hút thuốc lá và thuốc lá điện tử');

-- Rượu bia
UPDATE residence_notices SET body = 'Không mang rượu, bia vào KTX; không uống rượu bia trong phòng ở và khu sinh hoạt chung. Say xỉn gây mất trật tự sẽ bị lập biên bản và xử lý theo mục "Xử lý vi phạm nội quy".
Căn cứ: Luật Phòng, chống tác hại của rượu, bia 2019 (Điều 10: không uống rượu, bia tại cơ sở giáo dục trong thời gian học tập, làm việc); nội quy KTX.'
WHERE notice_type = 'rule' AND title = 'Rượu bia';
INSERT INTO residence_notices (notice_type, title, body, audience, status, created_by)
SELECT 'rule', 'Rượu bia', 'Không mang rượu, bia vào KTX; không uống rượu bia trong phòng ở và khu sinh hoạt chung. Say xỉn gây mất trật tự sẽ bị lập biên bản và xử lý theo mục "Xử lý vi phạm nội quy".
Căn cứ: Luật Phòng, chống tác hại của rượu, bia 2019 (Điều 10: không uống rượu, bia tại cơ sở giáo dục trong thời gian học tập, làm việc); nội quy KTX.', 'all', 'published', (SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1)
FROM DUAL
WHERE EXISTS (SELECT 1 FROM users WHERE role = 'admin')
  AND NOT EXISTS (SELECT 1 FROM residence_notices WHERE notice_type = 'rule' AND title = 'Rượu bia');

-- Nuôi thú cưng
UPDATE residence_notices SET body = 'Không nuôi chó, mèo hay bất kỳ thú cưng nào trong KTX, kể cả nuôi tạm vài ngày. Vi phạm có thể bị chấm dứt hợp đồng lưu trú.
Căn cứ: Điều 6 khoản 2 và Điều 7 khoản 1 Quy chế công tác HSSV nội trú ban hành kèm Thông tư 27/2011/TT-BGDĐT (vệ sinh môi trường, không ảnh hưởng người khác); nội quy KTX.'
WHERE notice_type = 'rule' AND title = 'Nuôi thú cưng';
INSERT INTO residence_notices (notice_type, title, body, audience, status, created_by)
SELECT 'rule', 'Nuôi thú cưng', 'Không nuôi chó, mèo hay bất kỳ thú cưng nào trong KTX, kể cả nuôi tạm vài ngày. Vi phạm có thể bị chấm dứt hợp đồng lưu trú.
Căn cứ: Điều 6 khoản 2 và Điều 7 khoản 1 Quy chế công tác HSSV nội trú ban hành kèm Thông tư 27/2011/TT-BGDĐT (vệ sinh môi trường, không ảnh hưởng người khác); nội quy KTX.', 'all', 'published', (SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1)
FROM DUAL
WHERE EXISTS (SELECT 1 FROM users WHERE role = 'admin')
  AND NOT EXISTS (SELECT 1 FROM residence_notices WHERE notice_type = 'rule' AND title = 'Nuôi thú cưng');

-- Báo hỏng và sửa chữa tài sản
UPDATE residence_notices SET body = 'Khi thiết bị trong phòng bị hỏng (đèn, quạt, vòi nước, khóa cửa…), tạo yêu cầu sửa chữa trên ứng dụng ở mục Dịch vụ. Hư hỏng thông thường được xử lý trong 48 giờ. Tài sản bị làm hỏng do sử dụng sai cách thì người gây ra phải bồi thường theo giá thị trường.
Căn cứ: Điều 6 khoản 5 Quy chế công tác HSSV nội trú ban hành kèm Thông tư 27/2011/TT-BGDĐT (bồi thường hư hỏng, mất mát tài sản).'
WHERE notice_type = 'rule' AND title = 'Báo hỏng và sửa chữa tài sản';
INSERT INTO residence_notices (notice_type, title, body, audience, status, created_by)
SELECT 'rule', 'Báo hỏng và sửa chữa tài sản', 'Khi thiết bị trong phòng bị hỏng (đèn, quạt, vòi nước, khóa cửa…), tạo yêu cầu sửa chữa trên ứng dụng ở mục Dịch vụ. Hư hỏng thông thường được xử lý trong 48 giờ. Tài sản bị làm hỏng do sử dụng sai cách thì người gây ra phải bồi thường theo giá thị trường.
Căn cứ: Điều 6 khoản 5 Quy chế công tác HSSV nội trú ban hành kèm Thông tư 27/2011/TT-BGDĐT (bồi thường hư hỏng, mất mát tài sản).', 'all', 'published', (SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1)
FROM DUAL
WHERE EXISTS (SELECT 1 FROM users WHERE role = 'admin')
  AND NOT EXISTS (SELECT 1 FROM residence_notices WHERE notice_type = 'rule' AND title = 'Báo hỏng và sửa chữa tài sản');

-- Gửi xe
UPDATE residence_notices SET body = 'Sinh viên nội trú được gửi một xe máy hoặc xe đạp tại bãi xe KTX bằng thẻ cư trú, phí gửi tính theo tháng. Xe phải dựng đúng khu vực, không đậu ở sảnh hay hành lang, không chắn lối thoát hiểm. Ban quản lý không chịu trách nhiệm với đồ để trong cốp hoặc treo trên xe.
Căn cứ: nội quy KTX; Luật Phòng cháy, chữa cháy và cứu nạn, cứu hộ 2024 (giữ thông thoáng lối thoát nạn).'
WHERE notice_type = 'rule' AND title = 'Gửi xe';
INSERT INTO residence_notices (notice_type, title, body, audience, status, created_by)
SELECT 'rule', 'Gửi xe', 'Sinh viên nội trú được gửi một xe máy hoặc xe đạp tại bãi xe KTX bằng thẻ cư trú, phí gửi tính theo tháng. Xe phải dựng đúng khu vực, không đậu ở sảnh hay hành lang, không chắn lối thoát hiểm. Ban quản lý không chịu trách nhiệm với đồ để trong cốp hoặc treo trên xe.
Căn cứ: nội quy KTX; Luật Phòng cháy, chữa cháy và cứu nạn, cứu hộ 2024 (giữ thông thoáng lối thoát nạn).', 'all', 'published', (SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1)
FROM DUAL
WHERE EXISTS (SELECT 1 FROM users WHERE role = 'admin')
  AND NOT EXISTS (SELECT 1 FROM residence_notices WHERE notice_type = 'rule' AND title = 'Gửi xe');

-- Chuyển phòng và trả phòng
UPDATE residence_notices SET body = 'Muốn chuyển hoặc đổi phòng, sinh viên gửi đơn trên ứng dụng ít nhất 7 ngày trước và chỉ được chuyển khi phòng mới còn chỗ; không tự ý đổi giường, đổi phòng hay nhường chỗ cho người khác. Khi trả phòng phải dọn sạch giường tủ, bàn giao chìa khóa và thẻ cư trú; Ban quản lý kiểm tra tài sản trước khi hoàn tiền đặt cọc trong 10 ngày làm việc.
Căn cứ: Điều 7 khoản 2 và Điều 9 khoản 3 Quy chế công tác HSSV nội trú ban hành kèm Thông tư 27/2011/TT-BGDĐT.'
WHERE notice_type = 'rule' AND title = 'Chuyển phòng và trả phòng';
INSERT INTO residence_notices (notice_type, title, body, audience, status, created_by)
SELECT 'rule', 'Chuyển phòng và trả phòng', 'Muốn chuyển hoặc đổi phòng, sinh viên gửi đơn trên ứng dụng ít nhất 7 ngày trước và chỉ được chuyển khi phòng mới còn chỗ; không tự ý đổi giường, đổi phòng hay nhường chỗ cho người khác. Khi trả phòng phải dọn sạch giường tủ, bàn giao chìa khóa và thẻ cư trú; Ban quản lý kiểm tra tài sản trước khi hoàn tiền đặt cọc trong 10 ngày làm việc.
Căn cứ: Điều 7 khoản 2 và Điều 9 khoản 3 Quy chế công tác HSSV nội trú ban hành kèm Thông tư 27/2011/TT-BGDĐT.', 'all', 'published', (SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1)
FROM DUAL
WHERE EXISTS (SELECT 1 FROM users WHERE role = 'admin')
  AND NOT EXISTS (SELECT 1 FROM residence_notices WHERE notice_type = 'rule' AND title = 'Chuyển phòng và trả phòng');

-- Xử lý vi phạm nội quy
UPDATE residence_notices SET body = 'Vi phạm nghĩa vụ hoặc các hành vi bị cấm trong nội quy: lần thứ nhất bị khiển trách; từ lần thứ hai trở lên bị cảnh cáo hoặc xem xét chấm dứt hợp đồng nội trú. Ban quản lý phối hợp với phòng Công tác sinh viên của trường khi xử lý kỷ luật; hành vi vi phạm pháp luật được chuyển cơ quan chức năng. Người gây thiệt hại tài sản phải bồi thường.
Căn cứ: Điều 20 khoản 2, Điều 17 khoản 3 và Điều 6 khoản 5 Quy chế công tác HSSV nội trú ban hành kèm Thông tư 27/2011/TT-BGDĐT.'
WHERE notice_type = 'rule' AND title = 'Xử lý vi phạm nội quy';
INSERT INTO residence_notices (notice_type, title, body, audience, status, created_by)
SELECT 'rule', 'Xử lý vi phạm nội quy', 'Vi phạm nghĩa vụ hoặc các hành vi bị cấm trong nội quy: lần thứ nhất bị khiển trách; từ lần thứ hai trở lên bị cảnh cáo hoặc xem xét chấm dứt hợp đồng nội trú. Ban quản lý phối hợp với phòng Công tác sinh viên của trường khi xử lý kỷ luật; hành vi vi phạm pháp luật được chuyển cơ quan chức năng. Người gây thiệt hại tài sản phải bồi thường.
Căn cứ: Điều 20 khoản 2, Điều 17 khoản 3 và Điều 6 khoản 5 Quy chế công tác HSSV nội trú ban hành kèm Thông tư 27/2011/TT-BGDĐT.', 'all', 'published', (SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1)
FROM DUAL
WHERE EXISTS (SELECT 1 FROM users WHERE role = 'admin')
  AND NOT EXISTS (SELECT 1 FROM residence_notices WHERE notice_type = 'rule' AND title = 'Xử lý vi phạm nội quy');

SELECT COUNT(*) AS published_rules FROM residence_notices WHERE notice_type = 'rule' AND status = 'published';
