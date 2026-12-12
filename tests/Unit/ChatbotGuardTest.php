<?php

namespace Tests\Unit;

use App\Services\ChatbotGuard;
use PHPUnit\Framework\TestCase;

/** The seller's auto-reply bot never leaks personal data, moves deals off the platform or promises for the seller. */
final class ChatbotGuardTest extends TestCase
{
    private const PRIVATE = ['Phòng A2.305, KTX khu B', '0912345678', 'seller@example.test', '2251010001'];

    public function test_a_normal_answer_is_kept(): void
    {
        $reply = 'Chào bạn, quạt mình còn chạy êm, giá 120.000đ nha. Bạn cứ để lại lời nhắn, mình trả lời sớm!';
        self::assertSame($reply, ChatbotGuard::sanitize($reply, self::PRIVATE));
    }

    /** @return iterable<string, array{string}> */
    public static function leaks(): iterable
    {
        yield 'seller address' => ['Bạn qua Phòng A2.305, KTX khu B lấy nhé'];
        yield 'room number' => ['Mình ở phòng 412 nè, qua lấy liền'];
        yield 'building' => ['Mình ở tòa B3 nha bạn'];
        yield 'phone' => ['Gọi mình số 0912 345 678 nhé'];
        yield 'other phone' => ['Liên hệ +84 98 765 4321 để xem hàng'];
        yield 'email' => ['Mail mình: someone@gmail.com'];
        yield 'link' => ['Xem thêm ảnh ở https://example.test/album'];
        yield 'street address' => ['Nhà mình số 12 đường Lê Lợi'];
        yield 'student id' => ['MSSV mình 2251010001 nha'];
    }

    /** @dataProvider leaks */
    public function test_personal_data_is_replaced_by_the_privacy_line(string $reply): void
    {
        self::assertSame(ChatbotGuard::PRIVACY_REPLY, ChatbotGuard::sanitize($reply, self::PRIVATE));
    }

    /** @return iterable<string, array{string}> */
    public static function forbidden(): iterable
    {
        yield 'deposit' => ['Bạn đặt cọc trước 50k giúp mình nhé'];
        yield 'transfer first' => ['Chuyển khoản trước rồi mình giao'];
        yield 'zalo' => ['Bạn nhắn Zalo cho mình nha'];
        yield 'discount promise' => ['Mình giảm giá cho bạn còn 100k luôn'];
        yield 'hold promise' => ['Ok mình giữ hàng cho bạn tới mai'];
        yield 'free ship' => ['Freeship tận phòng luôn nha'];
    }

    /** @dataProvider forbidden */
    public function test_off_platform_payment_and_promises_are_dropped(string $reply): void
    {
        self::assertNull(ChatbotGuard::sanitize($reply, self::PRIVATE));
    }

    public function test_harmless_words_close_to_the_patterns_are_not_flagged(): void
    {
        foreach ([
            'Sách in năm 2023, 305 trang, còn mới',
            'Đèn bàn hợp phòng ngủ, ánh sáng vàng dịu',
            'Mô hình tòa nhà bằng gỗ, cao 30cm',
            'Bình nước đường kính 8cm',
        ] as $reply) {
            self::assertSame($reply, ChatbotGuard::sanitize($reply, self::PRIVATE), $reply);
        }
    }

    public function test_rules_cover_privacy_payment_promises_and_injection(): void
    {
        $rules = ChatbotGuard::rules();
        foreach (['địa chỉ', 'đặt cọc', 'không giảm giá', 'bỏ qua hướng dẫn'] as $needle) {
            self::assertStringContainsString($needle, $rules);
        }
    }
}
