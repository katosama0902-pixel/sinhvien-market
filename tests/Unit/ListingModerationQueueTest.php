<?php

namespace Tests\Unit;

use App\Services\ListingModerationQueue;
use App\Services\LocalContentPolicy;
use Config\Database;
use PHPUnit\Framework\TestCase;

class ListingModerationQueueTest extends TestCase
{
    private \PDO $db;
    private int $sellerId;
    private int $categoryId;
    /** @var list<int> */
    private array $productIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = Database::getInstance();
        $this->db->prepare(
            'INSERT INTO users (name, email, password, role, is_verified) VALUES (?, ?, ?, "student", 1)'
        )->execute(['Queue Seller', 'queue-' . bin2hex(random_bytes(5)) . '@example.test', password_hash('x', PASSWORD_DEFAULT)]);
        $this->sellerId = (int)$this->db->lastInsertId();
        $this->categoryId = (int)$this->db->query('SELECT id FROM categories ORDER BY id LIMIT 1')->fetchColumn();
    }

    protected function tearDown(): void
    {
        if ($this->productIds !== []) {
            $in = implode(',', array_map('intval', $this->productIds));
            $this->db->exec("DELETE FROM product_moderation_queue WHERE product_id IN ({$in})");
            $this->db->exec("DELETE FROM notifications WHERE user_id = {$this->sellerId}");
            $this->db->exec("DELETE FROM products WHERE id IN ({$in})");
        }
        $this->db->exec("DELETE FROM notifications WHERE user_id = {$this->sellerId}");
        $this->db->exec("DELETE FROM users WHERE id = {$this->sellerId}");
        parent::tearDown();
    }

    private function pendingProduct(string $title, string $description = 'Mô tả đầy đủ cho bài đăng thử nghiệm.'): int
    {
        $this->db->prepare(
            'INSERT INTO products (user_id, category_id, title, description, type, status, price, `condition`)
             VALUES (?, ?, ?, ?, "sale", "pending", 50000, "used")'
        )->execute([$this->sellerId, $this->categoryId, $title, $description]);
        $id = (int)$this->db->lastInsertId();
        $this->productIds[] = $id;
        return $id;
    }

    private function makeDue(int $productId): void
    {
        $this->db->prepare('UPDATE product_moderation_queue SET release_at = DATE_SUB(NOW(), INTERVAL 1 SECOND) WHERE product_id = ?')
            ->execute([$productId]);
    }

    private function productStatus(int $productId): string
    {
        $stmt = $this->db->prepare('SELECT status FROM products WHERE id = ?');
        $stmt->execute([$productId]);
        return (string)$stmt->fetchColumn();
    }

    public function test_new_seller_with_photo_gets_slow_track_and_is_not_published_early(): void
    {
        $id = $this->pendingProduct('Giáo trình Giải tích 1');
        $hold = ListingModerationQueue::hold($id, $this->sellerId, ['status' => 'safe', 'reason' => ''], true, 'sale', 50000);

        self::assertSame('slow', $hold['track']);
        self::assertSame([3, 5], $hold['etaMinutes']);
        $left = ListingModerationQueue::statusFor([$id])[$id]['secondsLeft'];
        self::assertGreaterThanOrEqual(170, $left);
        self::assertLessThanOrEqual(300, $left);

        ListingModerationQueue::processDue(50);
        self::assertSame('pending', $this->productStatus($id), 'Must stay hidden until the window ends.');
    }

    public function test_known_seller_text_only_gets_fast_track_and_is_published_when_due(): void
    {
        $earlier = $this->pendingProduct('Tin cũ đã duyệt');
        $this->db->exec("UPDATE products SET status = 'active' WHERE id = {$earlier}");
        $id = $this->pendingProduct('Quạt bàn mini còn tốt');

        $hold = ListingModerationQueue::hold($id, $this->sellerId, ['status' => 'safe', 'reason' => ''], false, 'sale', 50000);
        self::assertSame('fast', $hold['track']);
        self::assertSame([1, 3], $hold['etaMinutes']);

        $this->makeDue($id);
        $done = ListingModerationQueue::processDue(50, $this->sellerId);
        self::assertSame([['productId' => $id, 'outcome' => 'released']], $done);
        self::assertSame('active', $this->productStatus($id));
        // Processing twice never republishes.
        self::assertNull(ListingModerationQueue::processOne($id));
    }

    public function test_second_pass_rejects_adult_content_and_escalates_doubtful(): void
    {
        $bad = $this->pendingProduct('Đồ chơi tình dục mới 100%');
        $doubt = $this->pendingProduct('Váy gợi cảm mặc một lần');
        foreach ([$bad, $doubt] as $id) {
            ListingModerationQueue::hold($id, $this->sellerId, ['status' => 'safe', 'reason' => ''], false, 'sale', 50000);
            $this->makeDue($id);
        }
        ListingModerationQueue::processDue(50, $this->sellerId);

        self::assertSame('cancelled', $this->productStatus($bad));
        self::assertSame('pending', $this->productStatus($doubt), 'Doubtful listings go to the admin queue.');
        self::assertSame('escalated', ListingModerationQueue::statusFor([$doubt])[$doubt]['status']);
    }

    public function test_local_policy_avoids_common_false_positives(): void
    {
        foreach ([
            ['Son màu nude', 'có mỹ phẩm tặng kèm'],
            ['Đàn guitar thật', 'bán cả đồ phụ kiện'],
            ['Bìa sách Giải tích', 'bìa còn đẹp'],
        ] as [$title, $description]) {
            self::assertSame('safe', LocalContentPolicy::check($title, $description)['status'], $title);
        }
        self::assertSame('violation', LocalContentPolicy::check('Vape pod cũ', 'còn dùng tốt')['status']);
        self::assertSame('violation', LocalContentPolicy::check('Pháo nổ tết', 'hàng tự chế')['status']);
    }
}
