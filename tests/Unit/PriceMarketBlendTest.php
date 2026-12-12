<?php

namespace Tests\Unit;

use App\Services\Matching\PriceAdvisor;
use PHPUnit\Framework\TestCase;

/** Price suggestion blended with the web market price, image-scan condition and the source line. */
final class PriceMarketBlendTest extends TestCase
{
    private function fans(): array
    {
        return [
            ['id' => 1, 'title' => 'Quạt bàn Senko còn tốt', 'price' => 150000, 'condition' => 'used', 'status' => 'sold'],
            ['id' => 2, 'title' => 'Quạt bàn mini để bàn học', 'price' => 120000, 'condition' => 'used', 'status' => 'sold'],
            ['id' => 3, 'title' => 'Quạt bàn Asia như mới', 'price' => 200000, 'condition' => 'like_new', 'status' => 'active'],
            ['id' => 4, 'title' => 'Quạt bàn cũ chạy êm', 'price' => 130000, 'condition' => 'used', 'status' => 'active'],
            ['id' => 5, 'title' => 'Quạt bàn kẹp đầu giường', 'price' => 140000, 'condition' => 'used', 'status' => 'sold'],
        ];
    }

    private function market(array $override = []): array
    {
        return $override + ['newPrice' => 400000, 'usedLow' => 150000, 'usedHigh' => 250000, 'note' => '', 'method' => 'google_search',
            'sources' => [['title' => 'chotot.com', 'url' => 'https://example.test/a'], ['title' => 'dienmayxanh.com', 'url' => 'https://example.test/b']]];
    }

    public function test_without_market_the_advice_is_unchanged_and_has_no_blend(): void
    {
        $advice = PriceAdvisor::advise(['title' => 'Quạt bàn', 'condition' => 'used'], $this->fans(), ['role' => 'seller']);

        self::assertNull($advice['marketRange']);
        self::assertNull($advice['weights']);
        self::assertSame($advice['platformRange']['fair'], $advice['fairPrice']);
    }

    public function test_market_price_moves_the_fair_price_towards_the_web_price(): void
    {
        $plain = PriceAdvisor::advise(['title' => 'Quạt bàn', 'condition' => 'used'], $this->fans(), ['role' => 'seller']);
        $blend = PriceAdvisor::advise(['title' => 'Quạt bàn', 'condition' => 'used'], $this->fans(),
            ['role' => 'seller', 'market' => $this->market()]);

        // Web used range 150–250k is above the marketplace (~130k): the blend sits between them.
        self::assertGreaterThan($plain['fairPrice'], $blend['fairPrice']);
        self::assertLessThan(200000, $blend['fairPrice']);
        self::assertSame(0.7, $blend['weights']['platform']);
        self::assertSame(0, $blend['fairPrice'] % PriceAdvisor::ROUND_TO);
        self::assertStringContainsString('Google Search', $blend['basis']);
    }

    public function test_market_alone_prices_an_item_the_marketplace_has_never_seen(): void
    {
        $advice = PriceAdvisor::advise(['title' => 'Kính cận Rayban', 'condition' => 'used'], $this->fans(),
            ['role' => 'seller', 'market' => $this->market(['newPrice' => 2000000, 'usedLow' => 600000, 'usedHigh' => 900000])]);

        self::assertSame([], $advice['comparables']);
        self::assertSame(['low' => 600000, 'high' => 900000], $advice['fairRange']);
        self::assertSame('medium', $advice['confidence']);
        self::assertSame(0.0, $advice['weights']['platform']);
    }

    public function test_second_hand_value_never_exceeds_the_new_price(): void
    {
        // Only a shop price is known; even "new" condition stays below it.
        $advice = PriceAdvisor::advise(['title' => 'Kính cận', 'condition' => 'new'], [],
            ['role' => 'seller', 'market' => $this->market(['newPrice' => 500000, 'usedLow' => null, 'usedHigh' => null])]);

        self::assertLessThanOrEqual(475000, $advice['fairRange']['high']);
        self::assertLessThanOrEqual($advice['fairRange']['high'], $advice['suggestedListPrice']);
    }

    public function test_image_scan_only_lowers_the_condition_when_it_is_confident(): void
    {
        self::assertSame('used', PriceAdvisor::cautiousCondition('like_new', 'used', 'high'));
        self::assertSame('like_new', PriceAdvisor::cautiousCondition('like_new', 'new', 'high'));
        self::assertSame('like_new', PriceAdvisor::cautiousCondition('like_new', 'worn', 'low'));
        self::assertSame('worn', PriceAdvisor::cautiousCondition('used', 'worn', 'medium'));
        self::assertSame('used', PriceAdvisor::cautiousCondition('bogus', null, 'high'));
    }

    public function test_attribution_names_gemini_the_marketplace_and_the_web_sources(): void
    {
        $line = PriceAdvisor::attribution(50000, 3, true, 'google_search', $this->market()['sources']);

        self::assertStringStartsWith('Định giá 50.000đ – Nguồn: Hệ thống AI Gemini (quét ảnh, tra giá thị trường qua Google Search)', $line);
        self::assertStringContainsString('3 món tương tự trên SinhVienMarket', $line);
        self::assertStringContainsString('thông tin bên ngoài: chotot.com, dienmayxanh.com', $line);

        $local = PriceAdvisor::attribution(null, 4, false, null, []);
        self::assertSame('Nguồn: 4 món tương tự trên SinhVienMarket', $local);

        $estimate = PriceAdvisor::attribution(50000, 0, false, 'ai_estimate', []);
        self::assertSame('Định giá 50.000đ – Nguồn: Hệ thống AI Gemini (ước tính giá thị trường) + thuật toán so sánh giá của SinhVienMarket', $estimate);
    }

    public function test_an_ai_estimate_weighs_less_than_web_prices_and_stays_low_confidence(): void
    {
        $estimate = $this->market(['method' => 'ai_estimate', 'sources' => []]);
        $web = PriceAdvisor::advise(['title' => 'Quạt bàn', 'condition' => 'used'], $this->fans(), ['role' => 'seller', 'market' => $this->market()]);
        $ai = PriceAdvisor::advise(['title' => 'Quạt bàn', 'condition' => 'used'], $this->fans(), ['role' => 'seller', 'market' => $estimate]);
        $alone = PriceAdvisor::advise(['title' => 'Kính cận', 'condition' => 'used'], [], ['role' => 'seller', 'market' => $estimate]);

        self::assertGreaterThan($web['weights']['platform'], $ai['weights']['platform']);
        self::assertStringContainsString('AI Gemini ước tính', $ai['basis']);
        self::assertSame('low', $alone['confidence']);
        self::assertSame('ai_estimate', $alone['marketRange']['method']);
    }
}
