<?php

namespace App\Services;

use App\Models\Product;
use Config\Database;

/**
 * AI moderation hold.
 *
 * A listing that passes the first (Gemini + local rules) review is not published at
 * once: it waits for its review window, during which a second pass runs, and only
 * then goes live.
 *
 * - fast track, 1–3 minutes: text-only listing from a seller with an earlier
 *   approved listing, ordinary price, first pass without remarks;
 * - slow track, 3–5 minutes: photo to scan, new seller, auction, high price
 *   (≥ 5.000.000đ) or a first pass with remarks.
 *
 * Due items are processed by scripts/moderation_worker.php (cron / loop), and also
 * lazily when the seller opens "Tin của tôi" or anyone browses the product list,
 * so a demo without cron still publishes on time.
 *
 * MODERATION_HOLD=off publishes immediately (the automated test suites use it).
 */
class ListingModerationQueue
{
    public const FAST = [60, 180];
    public const SLOW = [180, 300];
    private const HIGH_PRICE = 5_000_000;

    public static function enabled(): bool
    {
        $flag = strtolower(trim((string)($_ENV['MODERATION_HOLD'] ?? getenv('MODERATION_HOLD') ?: 'on')));
        return !in_array($flag, ['off', '0', 'false', 'no'], true);
    }

    /**
     * Put a listing on hold. Returns what the seller should be told.
     *
     * @param array{status:string, reason:string, flags?:list<string>} $firstPass
     * @return array{track:string, releaseAt:string, etaMinutes:array{0:int,1:int}}
     */
    public static function hold(int $productId, int $sellerId, array $firstPass, bool $hasImage, string $type, ?int $price): array
    {
        $reasons = [];
        if ($hasImage) {
            $reasons[] = 'có ảnh cần quét';
        }
        if ($type === 'auction') {
            $reasons[] = 'đấu giá';
        }
        if ($price !== null && $price >= self::HIGH_PRICE) {
            $reasons[] = 'giá cao';
        }
        if (!self::sellerHasApprovedListing($sellerId, $productId)) {
            $reasons[] = 'người bán mới';
        }
        if (trim($firstPass['reason'] ?? '') !== '' && ($firstPass['flags'] ?? []) !== []) {
            $reasons[] = 'AI có ghi chú';
        }
        $track = $reasons === [] ? 'fast' : 'slow';
        [$min, $max] = $track === 'fast' ? self::FAST : self::SLOW;
        $seconds = random_int($min, $max);

        // The database clock decides (same clock processDue compares against).
        $db = Database::getInstance();
        $db->prepare(
            'INSERT INTO product_moderation_queue (product_id, track, status, release_at, reasons)
             VALUES (?, ?, "holding", DATE_ADD(NOW(), INTERVAL ? SECOND), ?)
             ON DUPLICATE KEY UPDATE track = VALUES(track), status = "holding",
                 release_at = VALUES(release_at), reasons = VALUES(reasons), processed_at = NULL, result_note = NULL'
        )->execute([$productId, $track, $seconds, $reasons === [] ? null : implode(', ', $reasons)]);
        $at = $db->prepare('SELECT release_at FROM product_moderation_queue WHERE product_id = ?');
        $at->execute([$productId]);
        $releaseAt = (string)$at->fetchColumn();

        return ['track' => $track, 'releaseAt' => $releaseAt, 'etaMinutes' => [intdiv($min, 60), intdiv($max, 60)]];
    }

    /**
     * Publish (or escalate) listings whose window has passed.
     *
     * @return list<array{productId:int, outcome:string}>
     */
    public static function processDue(int $limit = 20, ?int $sellerId = null): array
    {
        $db = Database::getInstance();
        $sql = 'SELECT q.product_id
                FROM product_moderation_queue q
                JOIN products p ON p.id = q.product_id
                WHERE q.status = "holding" AND q.release_at <= NOW()'
             . ($sellerId !== null ? ' AND p.user_id = ?' : '')
             . ' ORDER BY q.release_at ASC LIMIT ' . max(1, min(100, $limit));
        $stmt = $db->prepare($sql);
        $stmt->execute($sellerId !== null ? [$sellerId] : []);
        $done = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $productId) {
            $outcome = self::processOne((int)$productId);
            if ($outcome !== null) {
                $done[] = ['productId' => (int)$productId, 'outcome' => $outcome];
            }
        }
        return $done;
    }

    /** Second pass + publish for one due listing. Safe to call concurrently. */
    public static function processOne(int $productId): ?string
    {
        $db = Database::getInstance();
        // Claim the row first so two requests never publish the same listing twice.
        $claim = $db->prepare(
            'UPDATE product_moderation_queue SET status = "released", processed_at = NOW()
             WHERE product_id = ? AND status = "holding" AND release_at <= NOW()'
        );
        $claim->execute([$productId]);
        if ($claim->rowCount() !== 1) {
            return null;
        }

        $products = new Product();
        $product = $products->findById($productId);
        if (!$product || $product['status'] !== 'pending') {
            // An admin decided meanwhile (approved, rejected or removed): nothing to do.
            self::note($productId, 'released', 'Admin đã xử lý trước khi hết thời gian chờ.');
            return 'skipped';
        }

        $second = LocalContentPolicy::check((string)$product['title'], (string)$product['description']);
        $seller = (new \App\Models\User())->findById((int)$product['user_id']);
        if ($second['status'] === 'violation') {
            $products->updateStatus($productId, 'cancelled');
            $products->updateAiReview($productId, 'violation', $second['reason']);
            self::note($productId, 'rejected', $second['reason']);
            if ($seller) {
                try { NotificationService::notifyProductRejected((int)$seller['id'], $seller['email'], $seller['name'], $productId, (string)$product['title'], $second['reason']); } catch (\Throwable $e) {}
            }
            return 'rejected';
        }
        if ($second['status'] === 'suspicious') {
            $products->updateAiReview($productId, 'suspicious', $second['reason']);
            self::note($productId, 'escalated', $second['reason']);
            return 'escalated';
        }

        $products->updateStatus($productId, 'active');
        self::note($productId, 'released', 'Đã qua 2 vòng kiểm duyệt AI.');
        try { (new \App\Services\Matching\SmartSearchService())->indexProduct($productId); } catch (\Throwable $e) { error_log('Embedding on release failed: ' . $e->getMessage()); }
        if ($seller) {
            try { NotificationService::notifyProductApproved((int)$seller['id'], $seller['email'], $seller['name'], $productId, (string)$product['title']); } catch (\Throwable $e) {}
        }
        return 'released';
    }

    /**
     * Hold info for the seller's own listings, keyed by product id.
     *
     * @param list<int> $productIds
     * @return array<int, array<string, mixed>>
     */
    public static function statusFor(array $productIds): array
    {
        $ids = array_values(array_filter(array_map('intval', $productIds), fn (int $id): bool => $id > 0));
        if ($ids === []) {
            return [];
        }
        $db = Database::getInstance();
        $stmt = $db->prepare(
            'SELECT product_id, track, status, release_at, reasons, result_note,
                    GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), release_at)) AS seconds_left
             FROM product_moderation_queue
             WHERE product_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')'
        );
        $stmt->execute($ids);
        $out = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            [$min, $max] = $row['track'] === 'fast' ? self::FAST : self::SLOW;
            $out[(int)$row['product_id']] = [
                'track' => $row['track'],
                'status' => $row['status'],
                'releaseAt' => $row['release_at'],
                'secondsLeft' => (int)$row['seconds_left'],
                'etaLabel' => ($row['track'] === 'fast' ? 'Kiểm duyệt nhanh' : 'Kiểm duyệt kỹ')
                    . ' (' . intdiv($min, 60) . '–' . intdiv($max, 60) . ' phút)',
                'reasons' => $row['reasons'],
                'note' => $row['result_note'],
            ];
        }
        return $out;
    }

    private static function note(int $productId, string $status, string $note): void
    {
        Database::getInstance()->prepare(
            'UPDATE product_moderation_queue SET status = ?, result_note = ? WHERE product_id = ?'
        )->execute([$status, mb_substr($note, 0, 500), $productId]);
    }

    private static function sellerHasApprovedListing(int $sellerId, int $exceptProductId): bool
    {
        $stmt = Database::getInstance()->prepare(
            "SELECT 1 FROM products WHERE user_id = ? AND id <> ? AND status IN ('active', 'sold') LIMIT 1"
        );
        $stmt->execute([$sellerId, $exceptProductId]);
        return (bool)$stmt->fetchColumn();
    }
}
