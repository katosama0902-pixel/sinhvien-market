<?php

namespace App\Controllers;

use App\Models\MarketplaceMatching;
use App\Models\Product;
use App\Models\RateLimiter;
use App\Services\GoogleAiService;
use App\Services\Matching\PriceAdvisor;
use Core\ApiController;

/**
 * POST /api/marketplace/price-advice — "Trợ lý trả giá AI".
 *
 * Body, one of:
 *   { productId }                          advice for an existing sale listing; the viewer is the
 *                                          buyer, or the seller when it is their own listing;
 *   { title, categoryId, condition }       seller advice while writing a new listing.
 *
 * Prices come from PriceAdvisor (comparable listings, deterministic). Gemini only rewrites
 * the buyer's message more naturally; its text is used only if it keeps the offered amount.
 */
class PriceAdviceApiController extends ApiController
{
    public const LIMIT = 20;
    public const WINDOW_SECONDS = 300;

    public function advise(): void
    {
        $user = $this->requireApiAuth();
        $this->requireCsrf();
        $userId = (int)$user['id'];
        if (!(new RateLimiter())->hit('price_advice', 'user:' . $userId, self::LIMIT, self::WINDOW_SECONDS)) {
            $this->error('RATE_LIMITED', 'Bạn hỏi giá quá nhanh. Vui lòng thử lại sau ít phút.', 429);
        }
        $data = $this->requestData();
        $products = new Product();
        $matching = new MarketplaceMatching();

        $productId = filter_var($data['productId'] ?? null, FILTER_VALIDATE_INT);
        if ($productId) {
            $product = $products->findById((int)$productId);
            if (!$product || $product['status'] !== 'active') {
                $this->notFound('Không tìm thấy tin đăng đang bán.');
            }
            if ($product['type'] !== 'sale' || (int)$product['price'] <= 0) {
                $this->validationError('Trợ lý trả giá chỉ áp dụng cho tin bán có giá.');
            }
            $sellerId = (int)$product['user_id'];
            $role = $sellerId === $userId ? 'seller' : 'buyer';
            $context = ['role' => $role];
            if ($role === 'buyer') {
                $mine = $matching->currentBuildingId($userId);
                $theirs = $matching->currentBuildingId($sellerId);
                if ($mine !== null && $mine === $theirs) {
                    $context['sameBuilding'] = true;
                    $context['buildingName'] = $matching->buildingName($mine);
                }
            }
            $target = [
                'title' => (string)$product['title'], 'condition' => (string)$product['condition'],
                'price' => (int)$product['price'], 'createdAt' => $product['created_at'] ?? null,
            ];
            $advice = PriceAdvisor::advise($target, $products->priceComparables((int)$product['category_id'], (int)$product['id']), $context);
            $advice['productId'] = (int)$product['id'];
            $advice['listPrice'] = (int)$product['price'];
            [$advice['message'], $advice['messageSource']] = $this->message($advice, (string)$product['title']);
            $this->success($advice);
        }

        $title = trim((string)($data['title'] ?? ''));
        $categoryId = filter_var($data['categoryId'] ?? null, FILTER_VALIDATE_INT);
        $condition = (string)($data['condition'] ?? 'used');
        if (mb_strlen($title) < 3 || mb_strlen($title) > 150) {
            $this->validationError('Nhập tên món đồ (3–150 ký tự) để được gợi ý giá.');
        }
        if (!$categoryId || $categoryId < 1) {
            $this->validationError('Chọn danh mục để được gợi ý giá.');
        }
        if (!(new \App\Models\Category())->findById((int)$categoryId)) {
            $this->validationError('Danh mục không hợp lệ.');
        }
        if (!isset(PriceAdvisor::CONDITION_FACTOR[$condition])) {
            $this->validationError('Tình trạng không hợp lệ.');
        }
        $advice = PriceAdvisor::advise(['title' => $title, 'condition' => $condition],
            $products->priceComparables((int)$categoryId), ['role' => 'seller']);
        $advice['message'] = null;
        $advice['messageSource'] = null;
        $this->success($advice);
    }

    /** @return array{0:?string, 1:?string} message and where it came from ('ai' | 'template') */
    private function message(array $advice, string $title): array
    {
        $draft = PriceAdvisor::draftMessage($advice, $title);
        if ($draft === null) {
            return [null, null];
        }
        $amount = PriceAdvisor::vnd((int)$advice['suggestedOffer']);
        $prompt = "Viết lại tin nhắn trả giá dưới đây cho tự nhiên, lịch sự, kiểu sinh viên nói chuyện với nhau "
            . "(xưng mình – bạn), tối đa 45 chữ, KHÔNG đổi số tiền {$amount}, không thêm điều kiện mới, "
            . "không dùng markdown, chỉ trả về đúng tin nhắn:\n\n" . $draft;
        $ai = GoogleAiService::tryAsk($prompt, 8);
        $ai = $ai === null ? '' : trim(str_replace(['**', '__', '"'], '', $ai));
        $digits = fn (string $s): string => preg_replace('/\D/', '', $s);
        // Keep the model's wording only when it still states the exact offer.
        if ($ai !== '' && mb_strlen($ai) <= 400 && str_contains($digits($ai), $digits($amount))) {
            return [$ai, 'ai'];
        }
        return [$draft, 'template'];
    }
}
