<?php

namespace App\Services;

/**
 * "Trợ lý tìm đồ": the pure part of the shopping chatbox (no I/O, unit-tested).
 *
 *  - parseBudget() reads a budget written the way students type it: "dưới 200k",
 *    "tầm 1tr5", "khoảng 1,5 triệu", "300.000đ đổ lại", "150 nghìn".
 *  - searchText() drops the budget phrase so the search engine matches the item, not the number.
 *  - pick() splits the ranked listings into "fits the budget" and "similar price or a
 *    little more" (at most SLIGHTLY_MORE above the budget, or above the best match's
 *    price when the buyer gave no budget).
 *
 * Seller data shown by the chatbox is limited to name, verification, rating and number
 * of completed sales: never address, building, room, phone or email (see the controller).
 */
final class ShoppingAssistant
{
    /** "Nhỉnh hơn một chút": up to 25 % above the budget (or above the best match). */
    public const SLIGHTLY_MORE = 0.25;
    /** "Giá tương tự": within 15 % below the reference price. */
    public const SIMILAR_BELOW = 0.15;
    /** "Tầm/khoảng X" accepts X ± 10 % as fitting the budget. */
    public const AROUND = 0.10;
    /** Main picks must score at least this share of the best match's relevance… */
    public const STRONG_SHARE = 0.8;
    /** …comparison items at least this share (related, not necessarily the same item). */
    public const RELATED_SHARE = 0.6;
    public const MAX_PICKS = 4;
    public const MAX_SIMILAR = 4;

    private const UNIT = '(k|nghìn|nghin|ngàn|ngan|tr|triệu|trieu|củ|cu|đồng|dong|vnđ|vnd|đ)?';
    private const MAX_WORDS = '/(dưới|duoi|tối đa|toi da|không quá|khong qua|chưa tới|chua toi|max|rẻ hơn|re hon|<=?)\s*$/u';
    private const MAX_AFTER = '/^\s*(đổ lại|do lai|trở xuống|tro xuong|thôi|thoi)/u';
    private const LEAD_WORDS = '/(dưới|duoi|tối đa|toi da|không quá|khong qua|chưa tới|chua toi|max|tầm|tam|khoảng|khoang|cỡ|tầm giá|giá|gia|ngân sách|ngan sach|budget|~|<=?)\s*$/u';

    /**
     * @return array{amount:int, mode:'max'|'around', phrase:string}|null
     */
    public static function parseBudget(string $text): ?array
    {
        $t = mb_strtolower($text, 'UTF-8');
        $pattern = '/(\d+(?:[.,]\d+)*)\s*' . self::UNIT . '(\d)?(?![\p{L}\d])/u';
        if (!preg_match_all($pattern, $t, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return null;
        }
        foreach ($all as $m) {
            $unit = $m[2][0] ?? '';
            $amount = self::amount($m[1][0], $unit, $m[3][0] ?? '');
            if ($amount === null) {
                continue;
            }
            $offset = $m[0][1];
            $before = substr($t, 0, $offset);
            $after = substr($t, $offset + strlen($m[0][0]));
            $mode = preg_match(self::MAX_WORDS, $before) || preg_match(self::MAX_AFTER, $after) ? 'max' : 'around';

            // The phrase to remove from the search text: lead word + number + trailing "đổ lại".
            $start = $offset;
            if (preg_match(self::LEAD_WORDS, $before, $lead)) {
                $start -= strlen($lead[0]);
            }
            $end = $offset + strlen($m[0][0]);
            if (preg_match(self::MAX_AFTER, $after, $tail)) {
                $end += strlen($tail[0]);
            }
            return ['amount' => $amount, 'mode' => $mode, 'phrase' => substr($text, $start, $end - $start)];
        }
        return null;
    }

    /** The buyer's message without the budget phrase, squeezed. */
    private const FILLER = '/^\s*((mình|minh|tớ|to|em|tôi|toi|cho mình|cho em|bạn ơi|ad ơi|shop ơi)\s+)?((đang|dang)\s+)?((cần|can|muốn|muon|tìm|tim|kiếm|kiem|hỏi|hoi)\s+)*((mua|tìm|tim|kiếm|kiem)\s+)?((một|mot|1)\s+)?((cái|cai|chiếc|chiec|bộ|bo|cuốn|cuon)\s+)?/iu';

    public static function searchText(string $text, ?array $budget): string
    {
        if ($budget !== null && $budget['phrase'] !== '') {
            $pos = mb_stripos($text, $budget['phrase'], 0, 'UTF-8');
            if ($pos !== false) {
                $text = mb_substr($text, 0, $pos, 'UTF-8') . ' ' . mb_substr($text, $pos + mb_strlen($budget['phrase'], 'UTF-8'), null, 'UTF-8');
            }
        }
        $text = trim((string)preg_replace('/\s+/u', ' ', $text), " \t\n\r\0\x0B,.;:!?");
        $short = trim((string)preg_replace(self::FILLER, '', $text, 1));
        return mb_strlen($short) >= 2 ? $short : $text;
    }

    /**
     * @param list<array{id:int, price:?int, score?:float}> $ranked listings in relevance order (best first);
     *   'score' is the engine's total score (missing = equally relevant)
     * @param list<array{id:int, price:?int}> $band  extra listings of the same category in the price band
     *   (filled in by the controller) used when the relevant ones do not give enough comparisons
     * @return array{picks:list<array>, similar:list<array>, reference:?int, strongCount:int}
     *   every similar item gets 'label' ("Giá tương tự" or "Nhỉnh hơn ~N%") and 'deltaPercent'
     */
    public static function pick(array $ranked, ?array $budget, array $band = []): array
    {
        // Relevance relative to the best match: absolute scores differ between the semantic
        // and keyword modes, and a word shared by chance ("mini") must not make a pick.
        $top = 0.0;
        foreach ($ranked as $p) {
            $top = max($top, (float)($p['score'] ?? 1.0));
        }
        $share = static fn(array $p): float => $top > 0 ? (float)($p['score'] ?? 1.0) / $top : 0.0;
        $related = array_values(array_filter($ranked, static fn(array $p): bool => $share($p) >= self::RELATED_SHARE));
        $ranked = array_values(array_filter($related, static fn(array $p): bool => $share($p) >= self::STRONG_SHARE));
        $relatedPriced = array_values(array_filter($related, static fn(array $p): bool => $p['price'] !== null && (int)$p['price'] > 0));
        $priced = array_values(array_filter($ranked, static fn(array $p): bool => $p['price'] !== null && (int)$p['price'] > 0));

        if ($budget !== null) {
            $amount = (int)$budget['amount'];
                        $cap = $budget['mode'] === 'around' ? (int)ceil($amount * (1 + self::AROUND)) : $amount;
            $picks = array_values(array_filter($priced, static fn(array $p): bool => $p['price'] <= $cap));
            $reference = $amount;
        } else {
            $picks = $ranked;
            $first = array_values(array_filter($picks, static fn(array $p): bool => $p['price'] !== null && (int)$p['price'] > 0))[0] ?? null;
            $reference = $first === null ? null : (int)$first['price'];
            $cap = $reference ?? 0;
        }
        $picks = array_slice($picks, 0, self::MAX_PICKS);

        $similar = [];
        if ($reference !== null) {
            $shown = array_fill_keys(array_map(static fn(array $p): int => (int)$p['id'], $picks), true);
            $floor = $budget !== null ? $cap + 1 : (int)floor($reference * (1 - self::SIMILAR_BELOW));
            $ceiling = (int)ceil($reference * (1 + self::SLIGHTLY_MORE));
            $pool = array_merge($priced, $relatedPriced, array_values(array_filter($band, static fn(array $p): bool => $p['price'] !== null)));
            foreach ($pool as $p) {
                $id = (int)$p['id'];
                $price = (int)$p['price'];
                if (isset($shown[$id]) || $price < $floor || $price > $ceiling) {
                    continue;
                }
                $shown[$id] = true;
                $delta = (int)round(($price - $reference) / $reference * 100);
                $similar[] = $p + [
                    'deltaPercent' => $delta,
                    'label' => $delta <= 5 ? 'Giá tương tự' : 'Nhỉnh hơn ~' . $delta . '%',
                ];
            }
            // Relevant ones first (they came first in the pool), then the closest in price.
            $similar = array_slice($similar, 0, self::MAX_SIMILAR);

            // Nothing within reach: still show the cheapest real matches, marked with how far
            // above the budget they are, instead of an empty answer.
            if ($budget !== null && $picks === [] && $similar === [] && $priced !== []) {
                usort($priced, static fn(array $a, array $b): int => (int)$a['price'] <=> (int)$b['price']);
                foreach (array_slice($priced, 0, 2) as $p) {
                    $delta = (int)round(((int)$p['price'] - $reference) / $reference * 100);
                    $similar[] = $p + ['deltaPercent' => $delta, 'label' => 'Cao hơn ~' . $delta . '%'];
                }
            }
        }

        return ['picks' => $picks, 'similar' => $similar, 'reference' => $reference, 'strongCount' => count($ranked)];
    }

    /** Price band for the same-category comparison query: [min, max] in VND. */
    public static function band(?array $budget, ?int $reference): ?array
    {
        if ($reference === null) {
            return null;
        }
        if ($budget !== null) {
            $cap = $budget['mode'] === 'around' ? (int)ceil($reference * (1 + self::AROUND)) : $reference;
            return [$cap + 1, (int)ceil($reference * (1 + self::SLIGHTLY_MORE))];
        }
        return [(int)floor($reference * (1 - self::SIMILAR_BELOW)), (int)ceil($reference * (1 + self::SLIGHTLY_MORE))];
    }

    /** The chatbox's answer line, written from the numbers only (no model call, nothing invented). */
    public static function reply(string $query, ?array $budget, int $picks, int $similar, int $total): string
    {
        $what = '“' . $query . '”';
        $money = $budget === null ? '' : self::vnd((int)$budget['amount']);
        if ($picks === 0 && $similar === 0) {
            return $budget === null
                ? "Mình chưa thấy món nào khớp {$what} đang bán. Bạn thử mô tả khác (tên món, hãng, công dụng) hoặc đăng nhu cầu tìm mua để người bán chủ động liên hệ."
                : "Mình chưa thấy món {$what} nào trong tầm {$money}. Bạn thử nới ngân sách hoặc mô tả khác nhé.";
        }
        if ($budget !== null) {
            if ($picks === 0) {
                return "Chưa có món {$what} nào " . ($budget['mode'] === 'max' ? "dưới {$money}" : "trong tầm {$money}")
                    . ". Bên dưới là {$similar} món gần ngân sách nhất để bạn cân nhắc.";
            }
            $head = $picks > 0
                ? "Có {$picks} món {$what} " . ($budget['mode'] === 'max' ? "không quá {$money}" : "trong tầm {$money}") . '.'
                : "Chưa có món {$what} nào " . ($budget['mode'] === 'max' ? "dưới {$money}" : "đúng tầm {$money}") . '.';
            $tail = $similar > 0
                ? " Nếu nới thêm một chút, còn {$similar} món giá nhỉnh hơn (tối đa khoảng +" . (int)round(self::SLIGHTLY_MORE * 100) . '%).'
                : '';
            return $head . $tail;
        }
        $head = "Mình tìm được {$total} món hợp với {$what}; đây là " . min($picks, self::MAX_PICKS) . ' món sát nhất.';
        $tail = $similar > 0 ? " Bên dưới có {$similar} món giá tương tự hoặc nhỉnh hơn chút để bạn so sánh." : '';
        return $head . $tail;
    }

    public static function vnd(int $amount): string
    {
        return number_format($amount, 0, ',', '.') . 'đ';
    }

    private static function amount(string $number, string $unit, string $extraDigit): ?int
    {
        $multiplier = match ($unit) {
            'k', 'nghìn', 'nghin', 'ngàn', 'ngan' => 1000,
            'tr', 'triệu', 'trieu', 'củ', 'cu' => 1000000,
            default => 1,
        };
        if ($multiplier === 1 && preg_match('/^\d{1,3}([.,]\d{3})+$/', $number)) {
            $value = (float)str_replace(['.', ','], '', $number);       // 200.000 / 1,200,000
        } elseif (preg_match('/^\d+([.,]\d{3})+$/', $number) && $multiplier > 1) {
            $value = (float)str_replace(['.', ','], '', $number);       // "1.500 nghìn"
        } else {
            $value = (float)str_replace(',', '.', $number);              // 1,5 triệu / 1.5tr
        }
        if ($extraDigit !== '' && $multiplier === 1000000 && !str_contains($number, '.') && !str_contains($number, ',')) {
            $value += (int)$extraDigit / 10;                              // "1tr5" = 1,5 triệu
        } elseif ($extraDigit !== '') {
            return null;
        }
        $amount = (int)round($value * $multiplier);
        // Bare small numbers ("2 cái", "iphone 13") are not prices.
        if ($multiplier === 1 && $unit === '' && $amount < 1000) {
            return null;
        }
        if ($multiplier === 1 && in_array($unit, ['đ', 'đồng', 'dong', 'vnđ', 'vnd'], true) && $amount < 1000) {
            $amount *= 1000;                                              // "200đ" in chat almost always means 200k
        }
        return $amount >= 1000 && $amount <= 1000000000 ? $amount : null;
    }
}
