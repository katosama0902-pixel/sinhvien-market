<?php

namespace Tests\Unit;

use App\Services\AIModerationService;
use App\Services\Matching\ImageScreening;
use PHPUnit\Framework\TestCase;

final class ImageModerationTest extends TestCase
{
    /** Unit vector along axis $i, optionally tilted towards axis $j. */
    private static function vec(int $i, int $j = 0, float $tilt = 0.0): array
    {
        $v = array_fill(0, 8, 0.0);
        $v[$i] = 1.0;
        if ($tilt > 0) {
            $v[$j] = $tilt;
        }
        $n = sqrt(array_sum(array_map(fn ($x) => $x * $x, $v)));
        return array_map(fn ($x) => $x / $n, $v);
    }

    public function test_same_photo_from_another_seller_is_flagged_but_own_photo_is_not(): void
    {
        $photo = self::vec(1, 2, 0.05);
        $others = [10 => ['vector' => self::vec(1, 2, 0.06), 'sellerId' => 7]];

        $byOther = ImageScreening::screen($photo, 3, $others, [], []);
        $bySame = ImageScreening::screen($photo, 7, $others, [], []);

        self::assertSame(10, $byOther['duplicateOf']);
        self::assertSame('duplicate', $byOther['flags'][0]['code']);
        self::assertNull($bySame['duplicateOf']);
        self::assertSame([], $bySame['flags']);
    }

    public function test_different_photos_are_not_duplicates(): void
    {
        $result = ImageScreening::screen(self::vec(1), 3, [10 => ['vector' => self::vec(1, 2, 0.8), 'sellerId' => 7]], [], []);

        self::assertNull($result['duplicateOf']); // cosine ~0.78 < DUPLICATE_MIN
    }

    public function test_restricted_concept_needs_margin_over_ordinary_goods(): void
    {
        $image = self::vec(3, 4, 0.7); // close to axis 3 ("vape"), somewhat to axis 4 ("ordinary")
        $restricted = ['vape' => self::vec(3)];

        $clear = ImageScreening::screen($image, 1, [], $restricted, [self::vec(5)]);
        $ambiguous = ImageScreening::screen($image, 1, [], $restricted, [self::vec(3, 4, 0.7)]);

        self::assertSame('vape', $clear['concept']);
        self::assertSame('vape', $clear['flags'][0]['code']);
        self::assertNull($ambiguous['concept'], 'equally close to ordinary goods: no flag');
    }

    public function test_ticket_concept_explains_it_cannot_be_verified(): void
    {
        $result = ImageScreening::screen(self::vec(6), 1, [], ['ticket' => self::vec(6)], [self::vec(5)]);

        self::assertSame('ticket', $result['concept']);
        self::assertStringContainsString('không thể xác minh', $result['flags'][0]['text']);
    }

    public function test_parse_keeps_known_flags_only(): void
    {
        $review = AIModerationService::parse("```json\n{\"status\":\"violation\",\"reason\":\"Ảnh có vape\",\"flags\":[\"restricted\",\"made_up\"]}\n```");

        self::assertSame('violation', $review['status']);
        self::assertSame(['restricted'], $review['flags']);
    }

    public function test_ticket_is_never_auto_approved(): void
    {
        $review = AIModerationService::parse('{"status":"safe","reason":"Vé concert","flags":["ticket"]}');

        self::assertSame('suspicious', $review['status']);
    }

    public function test_unusable_answer_goes_to_admin_queue(): void
    {
        self::assertSame('suspicious', AIModerationService::parse(null)['status']);
        self::assertSame('suspicious', AIModerationService::parse('Xin lỗi, AI đang bận')['status']);
        self::assertSame('suspicious', AIModerationService::parse('{"status":"maybe"}')['status']);
    }

    public function test_screening_raises_safe_to_suspicious_but_never_lowers_or_rejects(): void
    {
        $hit = ['flags' => [['code' => 'duplicate', 'text' => 'Ảnh trùng']]];
        $safe = ['status' => 'safe', 'reason' => 'Hàng thông thường', 'flags' => []];
        $violation = ['status' => 'violation', 'reason' => 'Vape', 'flags' => ['restricted']];

        $raised = AIModerationService::combine($safe, $hit);
        self::assertSame('suspicious', $raised['status']);
        self::assertContains('screen:duplicate', $raised['flags']);
        self::assertStringContainsString('Ảnh trùng', $raised['reason']);
        self::assertSame('violation', AIModerationService::combine($violation, $hit)['status']);
        self::assertSame('safe', AIModerationService::combine($safe, null)['status']);
        self::assertSame('safe', AIModerationService::combine($safe, ['flags' => []])['status']);
    }
}
