<?php

namespace App\Services\Matching;

/**
 * AI Negotiator — price advice for second-hand student items.
 *
 * The numbers are computed here from comparable listings on the marketplace
 * (never invented by a language model):
 *   1. comparables = same category, ranked by Vietnamese BM25 on the title;
 *   2. each comparable price is converted to the target's condition
 *      (new 1.00, like_new 0.85, used 0.70, worn 0.50);
 *   3. asking prices of unsold listings are discounted (sellers usually come down),
 *      realised prices of sold items are used as is and weigh more;
 *   4. the fair range is the weighted 25th–75th percentile, the fair price the median.
 *
 * Pure: no database, no network. The controller fetches comparables and context.
 */
final class PriceAdvisor
{
    public const CONDITION_FACTOR = ['new' => 1.00, 'like_new' => 0.85, 'used' => 0.70, 'worn' => 0.50];
    /** Asking prices sit above what items actually sell for. */
    public const ASKING_DISCOUNT = 0.90;
    public const WEIGHT_SOLD = 1.0;
    public const WEIGHT_ACTIVE = 0.6;
    /** Comparables whose title matches at least this well count as "similar". */
    public const MIN_SIMILARITY = 0.30;
    public const MAX_COMPARABLES = 12;
    /** Self pick-up in the same dorm building saves the seller a trip: ask for ~5% off. */
    public const PICKUP_DISCOUNT = 0.05;
    public const STALE_LISTING_DAYS = 14;
    public const ROUND_TO = 5000;

    /**
     * @param array{title:string, condition:string, price?:int|null, createdAt?:string|null} $target
     * @param list<array{id:int, title:string, price:int, condition:string, status:string}> $candidates
     *        same-category listings; status 'sold' (price = realised price) or 'active' (asking price)
     * @param array{role?:string, sameBuilding?:bool, buildingName?:string|null, now?:int} $context
     *        role 'buyer' (default) or 'seller'
     */
    public static function advise(array $target, array $candidates, array $context = []): array
    {
        $role = ($context['role'] ?? 'buyer') === 'seller' ? 'seller' : 'buyer';
        $condition = isset(self::CONDITION_FACTOR[$target['condition'] ?? '']) ? $target['condition'] : 'used';
        $listPrice = isset($target['price']) && (int)$target['price'] > 0 ? (int)$target['price'] : null;

        $comparables = self::pickComparables((string)$target['title'], $candidates);
        $points = [];
        foreach ($comparables as $c) {
            $factor = self::CONDITION_FACTOR[$c['condition']] ?? self::CONDITION_FACTOR['used'];
            $adjusted = $c['price'] / $factor * self::CONDITION_FACTOR[$condition];
            $sold = $c['status'] === 'sold';
            if (!$sold) {
                $adjusted *= self::ASKING_DISCOUNT;
            }
            $points[] = ['value' => $adjusted, 'weight' => $sold ? self::WEIGHT_SOLD : self::WEIGHT_ACTIVE];
        }

        $confidence = count($points) >= 5 ? 'high' : (count($points) >= 3 ? 'medium' : 'low');
        if ($points) {
            $low = self::weightedQuantile($points, 0.25);
            $fair = self::weightedQuantile($points, 0.50);
            $high = self::weightedQuantile($points, 0.75);
            if (count($points) < 3) {
                // Too few comparables for a meaningful spread: widen around the median.
                $low = min($low, $fair * 0.85);
                $high = max($high, $fair * 1.15);
            }
        } elseif ($listPrice !== null) {
            // No comparables at all: fall back on the asking price itself.
            $fair = $listPrice * self::ASKING_DISCOUNT;
            $low = $listPrice * 0.80;
            $high = $listPrice;
        } else {
            return [
                'role' => $role, 'confidence' => 'none', 'fairRange' => null, 'fairPrice' => null,
                'verdict' => null, 'suggestedOffer' => null, 'maxPrice' => null, 'suggestedListPrice' => null,
                'terms' => [], 'comparables' => [],
                'basis' => 'Chưa có món tương tự trên sàn để so sánh giá.',
            ];
        }
        $low = self::round($low);
        $fair = max($low, self::round($fair));
        $high = max($fair, self::round($high));

        $verdict = null;
        if ($listPrice !== null) {
            $verdict = $listPrice < $low ? 'cheap' : ($listPrice > $high * 1.10 ? 'high' : 'fair');
        }

        $sameBuilding = !empty($context['sameBuilding']);
        $staleDays = null;
        if (!empty($target['createdAt'])) {
            $created = strtotime((string)$target['createdAt']);
            if ($created !== false) {
                $staleDays = intdiv(max(0, ($context['now'] ?? time()) - $created), 86400);
            }
        }

        $suggestedOffer = $maxPrice = $suggestedList = null;
        if ($role === 'buyer' && $listPrice !== null) {
            // Ceiling: never advise paying more than the asking price or the top of the fair range.
            $maxPrice = self::round(min($listPrice, $high));
            // Opening offer: a little under the fair price, extra off for self pick-up, but not insultingly low.
            $base = min($listPrice, $fair) * 0.92 * ($sameBuilding ? 1 - self::PICKUP_DISCOUNT : 1);
            $suggestedOffer = self::round(max($base, $low * 0.90, $listPrice * 0.60));
            $suggestedOffer = min($suggestedOffer, $maxPrice);
        } elseif ($role === 'seller') {
            // Leave ~8% of room for bargaining above the fair price, inside the range.
            $suggestedList = self::round(min($high, $fair * 1.08));
        }

        return [
            'role' => $role,
            'confidence' => $confidence,
            'fairRange' => ['low' => $low, 'high' => $high],
            'fairPrice' => $fair,
            'verdict' => $verdict,
            'suggestedOffer' => $suggestedOffer,
            'maxPrice' => $maxPrice,
            'suggestedListPrice' => $suggestedList,
            'terms' => self::terms($role, $sameBuilding, $context['buildingName'] ?? null, $staleDays, $suggestedOffer),
            'comparables' => array_map(fn (array $c): array => [
                'id' => $c['id'], 'title' => $c['title'], 'price' => $c['price'],
                'condition' => $c['condition'], 'status' => $c['status'],
            ], $comparables),
            'basis' => count($points)
                ? sprintf('Dựa trên %d món tương tự trên sàn (%d đã bán), quy đổi theo tình trạng.', count($points),
                    count(array_filter($comparables, fn ($c) => $c['status'] === 'sold')))
                : 'Chưa có món tương tự trên sàn; ước lượng từ giá người bán đưa ra.',
        ];
    }

    /** Ready-to-send message for the buyer, used when the language model is unavailable. */
    public static function draftMessage(array $advice, string $title): ?string
    {
        if ($advice['role'] !== 'buyer' || $advice['suggestedOffer'] === null) {
            return null;
        }
        $msg = sprintf('Chào bạn, mình quan tâm "%s". Bạn để lại cho mình %s được không?',
            $title, self::vnd($advice['suggestedOffer']));
        foreach ($advice['terms'] as $t) {
            if ($t['code'] === 'pickup') {
                $msg .= ' Mình ở cùng tòa nên qua lấy trực tiếp, bạn không phải giao.';
            }
            if ($t['code'] === 'fast') {
                $msg .= ' Mình thanh toán ngay khi nhận, chốt trong hôm nay luôn.';
            }
        }
        return $msg;
    }

    public static function vnd(int $amount): string
    {
        return number_format($amount, 0, ',', '.') . 'đ';
    }

    /** @return list<array{id:int, title:string, price:int, condition:string, status:string}> */
    private static function pickComparables(string $title, array $candidates): array
    {
        $candidates = array_values(array_filter($candidates, fn ($c) => (int)($c['price'] ?? 0) > 0));
        if (!$candidates) {
            return [];
        }
        $docs = [];
        foreach ($candidates as $i => $c) {
            $docs[$i] = (string)$c['title'];
        }
        $scores = VietnameseBm25::scores($title, $docs);
        arsort($scores);
        $picked = [];
        foreach ($scores as $i => $score) {
            if ($score < self::MIN_SIMILARITY || count($picked) >= self::MAX_COMPARABLES) {
                break;
            }
            $picked[] = $candidates[$i];
        }
        return $picked;
    }

    /** @param list<array{value:float, weight:float}> $points */
    private static function weightedQuantile(array $points, float $q): float
    {
        usort($points, fn ($a, $b) => $a['value'] <=> $b['value']);
        $total = array_sum(array_column($points, 'weight'));
        $acc = 0.0;
        foreach ($points as $p) {
            $acc += $p['weight'];
            if ($acc >= $q * $total) {
                return $p['value'];
            }
        }
        return end($points)['value'];
    }

    private static function round(float $value): int
    {
        return (int)max(self::ROUND_TO, round($value / self::ROUND_TO) * self::ROUND_TO);
    }

    /** @return list<array{code:string, text:string}> */
    private static function terms(string $role, bool $sameBuilding, ?string $building, ?int $staleDays, ?int $offer): array
    {
        $terms = [];
        if ($sameBuilding) {
            // Building names may already start with "Tòa" ("Tòa B"): don't say "tòa Tòa B".
            $named = $building !== null && trim($building) !== '';
            $hasPrefix = $named && str_starts_with(VietnameseBm25::stripDiacritics(trim($building)), 'toa ');
            $where = !$named ? 'cùng tòa KTX'
                : ($hasPrefix ? 'tòa ' . preg_replace('/^\S+\s+/u', '', trim($building)) : "tòa {$building}");
            $terms[] = ['code' => 'pickup', 'text' => $role === 'buyer'
                ? "Hai bạn ở {$where}: đề nghị tự qua lấy để xin giảm thêm khoảng 5%."
                : "Người mua ở {$where}: có thể giảm nhẹ nếu họ tự qua lấy."];
        }
        $terms[] = ['code' => 'fast', 'text' => $role === 'buyer'
            ? 'Thanh toán ngay khi nhận (COD hoặc chuyển khoản tại chỗ) và chốt trong 24 giờ: người bán thường dễ nhận lời hơn.'
            : 'Ưu tiên khách trả ngay khi nhận và chốt trong 24 giờ.'];
        if ($role === 'buyer' && $staleDays !== null && $staleDays >= self::STALE_LISTING_DAYS) {
            $terms[] = ['code' => 'stale', 'text' => "Tin đã đăng {$staleDays} ngày chưa bán: người bán có thể sẵn sàng giảm giá."];
        }
        if ($role === 'buyer' && $offer !== null) {
            $terms[] = ['code' => 'check', 'text' => 'Kiểm tra món đồ trước khi trả tiền; hẹn ở nơi đông người trong khuôn viên.'];
        }
        return $terms;
    }
}
