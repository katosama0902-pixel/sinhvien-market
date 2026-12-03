<?php

namespace Tests\Unit;

use App\Services\Matching\PriceAdvisor;
use PHPUnit\Framework\TestCase;

final class PriceAdvisorTest extends TestCase
{
    private function fans(): array
    {
        return [
            ['id' => 1, 'title' => 'Quạt bàn Senko còn tốt', 'price' => 150000, 'condition' => 'used', 'status' => 'sold'],
            ['id' => 2, 'title' => 'Quạt bàn mini để bàn học', 'price' => 120000, 'condition' => 'used', 'status' => 'sold'],
            ['id' => 3, 'title' => 'Quạt bàn Asia như mới', 'price' => 200000, 'condition' => 'like_new', 'status' => 'active'],
            ['id' => 4, 'title' => 'Quạt bàn cũ chạy êm', 'price' => 130000, 'condition' => 'used', 'status' => 'active'],
            ['id' => 5, 'title' => 'Quạt bàn kẹp đầu giường', 'price' => 140000, 'condition' => 'used', 'status' => 'sold'],
            ['id' => 6, 'title' => 'Giáo trình Giải tích 1', 'price' => 40000, 'condition' => 'used', 'status' => 'sold'],
        ];
    }

    public function test_unrelated_items_are_not_used_as_comparables(): void
    {
        $advice = PriceAdvisor::advise(['title' => 'Quạt bàn', 'condition' => 'used', 'price' => 180000], $this->fans());

        self::assertNotContains(6, array_column($advice['comparables'], 'id'));
        self::assertSame('high', $advice['confidence']);
    }

    public function test_buyer_gets_offer_inside_fair_range_and_never_above_asking(): void
    {
        $advice = PriceAdvisor::advise(['title' => 'Quạt bàn', 'condition' => 'used', 'price' => 180000], $this->fans());

        self::assertGreaterThanOrEqual($advice['fairRange']['low'], $advice['fairPrice']);
        self::assertLessThanOrEqual($advice['fairRange']['high'], $advice['fairPrice']);
        self::assertLessThanOrEqual(180000, $advice['maxPrice']);
        self::assertLessThanOrEqual($advice['maxPrice'], $advice['suggestedOffer']);
        self::assertLessThan(180000, $advice['suggestedOffer']);
        self::assertSame(0, $advice['suggestedOffer'] % PriceAdvisor::ROUND_TO);
    }

    public function test_verdict_flags_overpriced_and_cheap_listings(): void
    {
        $high = PriceAdvisor::advise(['title' => 'Quạt bàn', 'condition' => 'used', 'price' => 400000], $this->fans());
        $cheap = PriceAdvisor::advise(['title' => 'Quạt bàn', 'condition' => 'used', 'price' => 50000], $this->fans());

        self::assertSame('high', $high['verdict']);
        self::assertSame('cheap', $cheap['verdict']);
    }

    public function test_better_condition_raises_the_fair_price(): void
    {
        $used = PriceAdvisor::advise(['title' => 'Quạt bàn', 'condition' => 'used'], $this->fans(), ['role' => 'seller']);
        $new = PriceAdvisor::advise(['title' => 'Quạt bàn', 'condition' => 'new'], $this->fans(), ['role' => 'seller']);

        self::assertGreaterThan($used['fairPrice'], $new['fairPrice']);
        self::assertNotNull($new['suggestedListPrice']);
        self::assertNull($new['suggestedOffer']);
    }

    public function test_same_building_adds_pickup_term_and_lowers_offer(): void
    {
        $target = ['title' => 'Quạt bàn', 'condition' => 'used', 'price' => 180000];
        $far = PriceAdvisor::advise($target, $this->fans());
        $near = PriceAdvisor::advise($target, $this->fans(), ['sameBuilding' => true, 'buildingName' => 'B']);

        self::assertContains('pickup', array_column($near['terms'], 'code'));
        self::assertNotContains('pickup', array_column($far['terms'], 'code'));
        self::assertLessThanOrEqual($far['suggestedOffer'], $near['suggestedOffer']);
        self::assertStringContainsString('cùng tòa', (string)PriceAdvisor::draftMessage($near, 'Quạt bàn'));

        $named = PriceAdvisor::advise($target, $this->fans(), ['sameBuilding' => true, 'buildingName' => 'Tòa B']);
        $pickup = array_values(array_filter($named['terms'], fn ($t) => $t['code'] === 'pickup'))[0]['text'];
        self::assertStringContainsString('ở tòa B', $pickup);
        self::assertStringNotContainsString('tòa Tòa', $pickup);
    }

    public function test_stale_listing_is_mentioned(): void
    {
        $now = strtotime('2026-12-03 12:00:00');
        $advice = PriceAdvisor::advise(
            ['title' => 'Quạt bàn', 'condition' => 'used', 'price' => 180000, 'createdAt' => '2026-11-01 08:00:00'],
            $this->fans(), ['now' => $now]
        );

        self::assertContains('stale', array_column($advice['terms'], 'code'));
    }

    public function test_without_comparables_falls_back_on_asking_price_with_low_confidence(): void
    {
        $advice = PriceAdvisor::advise(['title' => 'Máy chiếu mini', 'condition' => 'used', 'price' => 900000], $this->fans());

        self::assertSame('low', $advice['confidence']);
        self::assertSame([], $advice['comparables']);
        self::assertLessThanOrEqual(900000, $advice['suggestedOffer']);
        self::assertGreaterThanOrEqual(540000, $advice['suggestedOffer']); // never below 60% of asking
    }

    public function test_nothing_to_compare_and_no_price_gives_no_numbers(): void
    {
        $advice = PriceAdvisor::advise(['title' => 'Máy chiếu mini', 'condition' => 'used'], [], ['role' => 'seller']);

        self::assertSame('none', $advice['confidence']);
        self::assertNull($advice['fairRange']);
        self::assertNull(PriceAdvisor::draftMessage($advice, 'Máy chiếu mini'));
    }
}
