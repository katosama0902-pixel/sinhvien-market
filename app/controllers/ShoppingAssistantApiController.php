<?php

namespace App\Controllers;

use App\Models\MarketplaceMatching;
use App\Models\RateLimiter;
use App\Services\Matching\SmartSearchService;
use App\Services\Matching\VietnameseBm25;
use App\Services\ShoppingAssistant;
use Core\ApiController;

/**
 * POST /api/assistant/shop — "Trợ lý tìm đồ" chatbox.
 *
 * The buyer types what they need in plain Vietnamese ("quạt mini dưới 150k"). The
 * message goes through the same smart search as the product search box (Gemini
 * embedding + Vietnamese BM25, keyword fallback when Gemini is unavailable), then
 * ShoppingAssistant splits the result into listings that fit the budget and listings
 * at a similar or slightly higher price, topped up with same-category listings.
 *
 * Every listing carries its photo URL and the seller's public trust signals only:
 * name, student verification, rating, completed sales, join date. The seller's
 * address, dorm building or room, phone and email are never selected or returned.
 * Public like the product list; rate limited and CSRF-protected like smart search.
 */
class ShoppingAssistantApiController extends ApiController
{
    public const GUEST_LIMIT = 10;
    public const USER_LIMIT = 30;
    public const WINDOW_SECONDS = 300;
    /** Minimum title BM25 (0–1) for a same-category listing to be offered as a comparison. */
    public const BAND_MIN_KEYWORD = 0.5;

    public function ask(): void
    {
        $this->requireCsrf();
        $data = $this->requestData();
        $message = is_scalar($data['message'] ?? null) ? trim((string)$data['message']) : '';
        if (mb_strlen($message) < 2 || mb_strlen($message) > 300) {
            $this->validationError('Bạn mô tả món cần tìm trong 2–300 ký tự nhé.');
        }
        $user = $this->currentUser();
        $userId = !empty($user['id']) ? (int)$user['id'] : null;
        $client = $userId !== null ? 'user:' . $userId : 'ip:' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        $max = $userId !== null ? self::USER_LIMIT : self::GUEST_LIMIT;
        if (!(new RateLimiter())->hit('shop_assistant', $client, $max, self::WINDOW_SECONDS)) {
            $this->error('RATE_LIMITED', 'Bạn hỏi hơi nhanh, đợi ít phút rồi hỏi tiếp nhé.', 429);
        }

        $budget = ShoppingAssistant::parseBudget($message);
        $query = ShoppingAssistant::searchText($message, $budget);
        if (mb_strlen($query) < 2) {
            $this->success([
                'reply' => 'Bạn muốn tìm món gì trong tầm ' . ShoppingAssistant::vnd((int)$budget['amount'])
                    . '? Ví dụ: "nồi cơm điện tầm 300k", "quạt mini dưới 150k".',
                'query' => '', 'budget' => $this->budgetDto($budget), 'mode' => null,
                'picks' => [], 'similar' => [],
            ]);
        }

        $search = (new SmartSearchService())->search([
            'description' => $query, 'categoryId' => null, 'budgetMax' => null, 'minCondition' => null,
            'buildingId' => null, 'allowExchange' => false, 'flags' => [], 'imageMime' => null, 'imageData' => null,
        ], $userId, 30);
        $ranked = array_map(static fn(array $r): array => [
            'id' => (int)$r['id'], 'title' => (string)$r['title'], 'type' => (string)$r['type'],
            'price' => $r['price'] === null ? null : (int)$r['price'], 'condition' => (string)$r['condition'],
            'categoryId' => (int)$r['categoryId'], 'categoryName' => (string)$r['categoryName'],
            'sellerId' => (int)$r['sellerId'], 'sellerName' => (string)$r['sellerName'],
            'sellerVerified' => (bool)$r['sellerVerified'], 'hasImage' => $r['imageUrl'] !== null,
            'score' => (float)$r['totalScore'],
        ], $search['results']);

        $first = ShoppingAssistant::pick($ranked, $budget);
        $band = [];
        $anchor = $first['picks'][0] ?? $ranked[0] ?? null;
        $range = ShoppingAssistant::band($budget, $first['reference']);
        if ($anchor !== null && $range !== null && count($first['similar']) < ShoppingAssistant::MAX_SIMILAR) {
            $band = array_map(static fn(array $p): array => [
                'id' => (int)$p['id'], 'title' => (string)$p['title'], 'type' => (string)$p['type'],
                'price' => $p['price'] === null ? null : (int)$p['price'], 'condition' => (string)$p['condition'],
                'categoryId' => (int)$p['category_id'], 'categoryName' => (string)$p['category_name'],
                'sellerId' => (int)$p['user_id'], 'sellerName' => (string)$p['seller_name'],
                'sellerVerified' => (bool)$p['seller_verified'], 'hasImage' => (int)$p['has_image'] === 1,
            ], (new MarketplaceMatching())->priceBand(
                (int)$anchor['categoryId'], $range[0], $range[1],
                array_map(static fn(array $p): int => $p['id'], $ranked), $userId, 20
            ));
            // Same category is not enough ("ổ cắm điện" next to "nồi cơm điện"): keep listings
            // whose title shares the query's words (Vietnamese BM25 on the title).
            $titles = [];
            foreach ($band as $p) {
                $titles[$p['id']] = $p['title'];
            }
            $kw = VietnameseBm25::scores($query, $titles);
            $band = array_values(array_filter($band, static fn(array $p): bool => ($kw[$p['id']] ?? 0.0) >= self::BAND_MIN_KEYWORD));
        }
        $picked = ShoppingAssistant::pick($ranked, $budget, $band);

        $stats = (new MarketplaceMatching())->sellerStats(array_map(
            static fn(array $p): int => (int)$p['sellerId'],
            array_merge($picked['picks'], $picked['similar'])
        ));
        $card = fn(array $p): array => $this->card($p, $stats);

        $this->success([
            'reply' => ShoppingAssistant::reply($query, $budget, count($picked['picks']), count($picked['similar']), $picked['strongCount']),
            'query' => $query,
            'budget' => $this->budgetDto($budget),
            'mode' => $search['mode'],
            'picks' => array_map($card, $picked['picks']),
            'similar' => array_map($card, $picked['similar']),
        ]);
    }

    private function budgetDto(?array $budget): ?array
    {
        return $budget === null ? null : ['amount' => (int)$budget['amount'], 'mode' => $budget['mode']];
    }

    /** One product card: photo, price, link, and the seller's public trust signals only. */
    private function card(array $p, array $stats): array
    {
        $s = $stats[(int)$p['sellerId']] ?? ['rating' => 0.0, 'ratingCount' => 0, 'soldCount' => 0, 'memberSince' => null];
        return [
            'id' => (int)$p['id'],
            'title' => $p['title'],
            'price' => $p['price'],
            'condition' => $p['condition'],
            'categoryName' => $p['categoryName'],
            'imageUrl' => $p['hasImage'] ? '/products/image?id=' . (int)$p['id'] : null,
            'url' => '/products/' . (int)$p['id'],
            'label' => $p['label'] ?? null,
            'deltaPercent' => $p['deltaPercent'] ?? null,
            'seller' => [
                'id' => (int)$p['sellerId'],
                'name' => $p['sellerName'],
                'verified' => $p['sellerVerified'],
                'rating' => $s['rating'],
                'ratingCount' => $s['ratingCount'],
                'soldCount' => $s['soldCount'],
                'memberSince' => $s['memberSince'],
            ],
        ];
    }
}
