<?php

namespace Tests\Unit;

use App\Services\ShoppingAssistant;
use PHPUnit\Framework\TestCase;

class ShoppingAssistantTest extends TestCase
{
    /** @dataProvider budgets */
    public function testParsesBudgetsWrittenTheWayStudentsType(string $text, ?int $amount, ?string $mode): void
    {
        $budget = ShoppingAssistant::parseBudget($text);
        $this->assertSame($amount, $budget['amount'] ?? null, $text);
        if ($mode !== null) {
            $this->assertSame($mode, $budget['mode'], $text);
        }
    }

    public static function budgets(): array
    {
        return [
            ['quạt mini dưới 150k', 150000, 'max'],
            ['nồi cơm điện tầm 300 nghìn', 300000, 'around'],
            ['laptop khoảng 1tr5', 1500000, 'around'],
            ['tai nghe 1,5 triệu', 1500000, 'around'],
            ['bàn học 200.000đ đổ lại', 200000, 'max'],
            ['iphone 13 tối đa 10tr', 10000000, 'max'],
            ['cần 2 cái móc treo', null, null],
            ['cân 15kg', null, null],
            ['sách giáo trình', null, null],
        ];
    }

    public function testSearchTextDropsTheBudgetPhrase(): void
    {
        $text = 'Quạt mini dưới 150k';
        $this->assertSame('Quạt mini', ShoppingAssistant::searchText($text, ShoppingAssistant::parseBudget($text)));
        $text = 'bàn học 200.000đ đổ lại cho phòng KTX';
        $this->assertSame('bàn học cho phòng KTX', ShoppingAssistant::searchText($text, ShoppingAssistant::parseBudget($text)));
    }

    public function testSearchTextDropsChatFiller(): void
    {
        $this->assertSame('giáo trình kinh tế', ShoppingAssistant::searchText('mình cần mua giáo trình kinh tế', null));
        $this->assertSame('nồi cơm', ShoppingAssistant::searchText('tìm cái nồi cơm', null));
        $this->assertSame('mua', ShoppingAssistant::searchText('mua', null));
    }

    public function testWeakMatchesNeverBecomePicksAndNearestIsShownWhenNothingFits(): void
    {
        $ranked = [
            ['id' => 1, 'price' => 250000, 'score' => 0.97], // the real "quạt mini"
            ['id' => 2, 'price' => 50000, 'score' => 0.62],  // only shares "mini"
        ];
        $out = ShoppingAssistant::pick($ranked, ['amount' => 150000, 'mode' => 'max', 'phrase' => '']);
        $this->assertSame([], $out['picks']);
        $this->assertSame([1], array_column($out['similar'], 'id'));
        $this->assertSame('Cao hơn ~67%', $out['similar'][0]['label']);
        $this->assertSame(1, $out['strongCount']);
    }

    public function testWithBudgetSplitsFittingAndSlightlyMore(): void
    {
        $ranked = [
            ['id' => 1, 'price' => 120000], ['id' => 2, 'price' => 160000],
            ['id' => 3, 'price' => 210000], ['id' => 4, 'price' => 90000], ['id' => 5, 'price' => null],
        ];
        $out = ShoppingAssistant::pick($ranked, ['amount' => 150000, 'mode' => 'max', 'phrase' => '']);
        $this->assertSame([1, 4], array_column($out['picks'], 'id'));
        // 160k is +7 % (slightly more); 210k is +40 %, too far.
        $this->assertSame([2], array_column($out['similar'], 'id'));
        $this->assertSame('Nhỉnh hơn ~7%', $out['similar'][0]['label']);
    }

    public function testWithoutBudgetComparesAroundTheBestMatch(): void
    {
        $ranked = [['id' => 1, 'price' => 200000]];
        $band = [['id' => 7, 'price' => 180000], ['id' => 8, 'price' => 240000], ['id' => 9, 'price' => 400000]];
        $out = ShoppingAssistant::pick($ranked, null, $band);
        $this->assertSame([1], array_column($out['picks'], 'id'));
        $this->assertSame([7, 8], array_column($out['similar'], 'id'));
        $this->assertSame('Giá tương tự', $out['similar'][0]['label']);
        $this->assertSame('Nhỉnh hơn ~20%', $out['similar'][1]['label']);
        $this->assertSame([170000, 250000], ShoppingAssistant::band(null, 200000));
    }

    public function testReplyIsBuiltFromCountsOnly(): void
    {
        $budget = ['amount' => 150000, 'mode' => 'max', 'phrase' => 'dưới 150k'];
        $this->assertStringContainsString('không quá 150.000đ', ShoppingAssistant::reply('quạt mini', $budget, 2, 1, 5));
        $this->assertStringContainsString('chưa thấy', ShoppingAssistant::reply('quạt mini', null, 0, 0, 0));
    }
}
