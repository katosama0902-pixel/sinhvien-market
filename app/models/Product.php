<?php

namespace App\Models;

use Core\Model;

/**
 * Product Model
 * Sẽ được triển khai đầy đủ trong Phase 4
 */
class Product extends Model
{
    /**
     * Lấy 1 bản ghi bằng ID cơ bản
     */
    public function findById(int $id): ?array
    {
        return $this->queryOne('SELECT * FROM products WHERE id = ? LIMIT 1', [$id]);
    }

    public function findByIdForUpdate(int $id): ?array
    {
        return $this->queryOne('SELECT * FROM products WHERE id = ? FOR UPDATE', [$id]);
    }

    /**
     * Lấy danh sách sản phẩm đang active (có phân trang)
     */
    public function getActive(int $limit = 12, int $offset = 0, int $categoryId = 0, string $condition = '', int $priceMin = 0, int $priceMax = 0, string $type = '', int $buildingId = 0): array
    {
        $sql = 'SELECT p.*, c.name AS category_name, u.name AS seller_name,
                       u.is_student_verified AS seller_verified,
                       a.id AS auction_id, a.start_price, a.floor_price,
                       a.decrease_amount, a.step_minutes, a.started_at, a.status AS auction_status
                FROM products p
                JOIN categories c  ON c.id = p.category_id
                JOIN users u       ON u.id = p.user_id
                LEFT JOIN auctions a ON a.product_id = p.id
                WHERE p.status = "active"';
        $params = [];

        [$filterSql, $filterParams] = $this->listFilterSql($categoryId, $condition, $priceMin, $priceMax, $type, $buildingId);
        $sql .= $filterSql;
        $params = array_merge($params, $filterParams);

        // Sắp xếp theo thời điểm mới nhất giữa created_at và bumped_at
        $sql .= ' ORDER BY GREATEST(p.created_at, COALESCE(p.bumped_at, \'2000-01-01\')) DESC LIMIT ? OFFSET ?';
        $params[] = $limit;
        $params[] = $offset;

        return $this->query($sql, $params);
    }

    /**
     * Tìm kiếm FULLTEXT theo từ khóa
     */
    public function search(string $keyword, int $categoryId = 0, int $limit = 12, int $offset = 0, string $condition = '', int $priceMin = 0, int $priceMax = 0, string $type = '', int $buildingId = 0): array
    {
        $sql = "SELECT p.*, c.name AS category_name, u.name AS seller_name,
                       u.is_student_verified AS seller_verified,
                       a.id AS auction_id, a.start_price, a.floor_price,
                       a.decrease_amount, a.step_minutes, a.started_at, a.status AS auction_status,
                       MATCH(p.title, p.description) AGAINST(? IN NATURAL LANGUAGE MODE) AS score
                FROM products p
                JOIN categories c  ON c.id = p.category_id
                JOIN users u       ON u.id = p.user_id
                LEFT JOIN auctions a ON a.product_id = p.id
                WHERE MATCH(p.title, p.description) AGAINST(? IN NATURAL LANGUAGE MODE)
                  AND p.status = 'active'";

        $params = [$keyword, $keyword];

        [$filterSql, $filterParams] = $this->listFilterSql($categoryId, $condition, $priceMin, $priceMax, $type, $buildingId);
        $sql .= $filterSql;
        $params = array_merge($params, $filterParams);

        $sql .= ' ORDER BY score DESC LIMIT ? OFFSET ?';
        $params[] = $limit;
        $params[] = $offset;

        return $this->query($sql, $params);
    }

    /**
     * Số tin active khớp bộ lọc (và từ khóa nếu có): cùng điều kiện với getActive()/search(),
     * để trang danh sách biết còn bao nhiêu tin chưa tải.
     */
    public function countListed(string $keyword = '', int $categoryId = 0, string $condition = '', int $priceMin = 0, int $priceMax = 0, string $type = '', int $buildingId = 0): int
    {
        $sql = 'SELECT COUNT(*) FROM products p WHERE p.status = "active"';
        $params = [];
        if ($keyword !== '') {
            $sql .= ' AND MATCH(p.title, p.description) AGAINST(? IN NATURAL LANGUAGE MODE)';
            $params[] = $keyword;
        }
        [$filterSql, $filterParams] = $this->listFilterSql($categoryId, $condition, $priceMin, $priceMax, $type, $buildingId);

        return $this->count($sql . $filterSql, array_merge($params, $filterParams));
    }

    /**
     * Điều kiện lọc chung của danh sách công khai.
     *
     * @return array{0: string, 1: list<int|string>}
     */
    private function listFilterSql(int $categoryId, string $condition, int $priceMin, int $priceMax, string $type, int $buildingId = 0): array
    {
        $sql = '';
        $params = [];
        if ($categoryId > 0) {
            $sql .= ' AND p.category_id = ?';
            $params[] = $categoryId;
        }
        if ($condition !== '' && in_array($condition, ['new', 'like_new', 'used', 'worn'])) {
            $sql .= ' AND p.condition = ?';
            $params[] = $condition;
        }
        if ($priceMin > 0) {
            $sql .= ' AND p.price >= ?';
            $params[] = $priceMin;
        }
        if ($priceMax > 0) {
            $sql .= ' AND p.price <= ?';
            $params[] = $priceMax;
        }
        if (in_array($type, ['sale', 'exchange', 'auction'], true)) {
            $sql .= ' AND p.type = ?';
            $params[] = $type;
        }
        if ($buildingId > 0) {
            // "Gần tôi": sellers who currently hold an active bed in the same building.
            $sql .= " AND p.user_id IN (
                SELECT a.user_id FROM residence_bed_allocations a
                JOIN residence_beds bd ON bd.id = a.bed_id
                JOIN residence_rooms r ON r.id = bd.room_id
                JOIN residence_floors f ON f.id = r.floor_id
                WHERE f.building_id = ? AND a.status = 'active' AND CURDATE() BETWEEN a.start_date AND a.end_date)";
            $params[] = $buildingId;
        }

        return [$sql, $params];
    }

    /**
     * Tìm kiếm nhanh cho Live Autocomplete
     */
    public function searchAjax(string $keyword, int $limit = 6): array
    {
        $keywordWildcard = "%{$keyword}%";
        $sql = "SELECT id, title, image, price, type, `condition`
                FROM products 
                WHERE (title LIKE ? OR description LIKE ?)
                  AND status = 'active'
                ORDER BY created_at DESC 
                LIMIT ?";
        
        return $this->query($sql, [$keywordWildcard, $keywordWildcard, $limit]);
    }

    /**
     * Lấy chi tiết sản phẩm kèm thông tin auction (nếu có)
     */
    public function findWithAuction(int $id): ?array
    {
        return $this->queryOne(
            'SELECT p.*, c.name AS category_name, u.name AS seller_name, u.phone AS seller_phone, u.dormitory_address AS seller_address, u.is_student_verified AS seller_verified,
                    a.start_price, a.floor_price, a.decrease_amount, a.step_minutes,
                    a.started_at, a.status AS auction_status, a.id AS auction_id
             FROM products p
             JOIN categories c ON c.id = p.category_id
             JOIN users u      ON u.id = p.user_id
             LEFT JOIN auctions a ON a.product_id = p.id
             WHERE p.id = ? LIMIT 1',
        [$id]
        );
    }

    /**
     * Lấy sản phẩm của một user cụ thể
     */
    public function getByUser(int $userId): array
    {
        return $this->query(
            'SELECT p.*, c.name AS category_name,
                    a.start_price, a.floor_price, a.decrease_amount, a.step_minutes,
                    a.started_at, a.status AS auction_status
             FROM products p
             JOIN categories c  ON c.id = p.category_id
             LEFT JOIN auctions a ON a.product_id = p.id
             WHERE p.user_id = ? ORDER BY p.created_at DESC',
        [$userId]
        );
    }

    /**
     * Tạo bài đăng sản phẩm mới
     */
    public function create(array $data): int
    {
        return $this->insert(
            'INSERT INTO products (user_id, category_id, title, description, image, type, price, `condition`)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [
            $data['user_id'],
            $data['category_id'],
            $data['title'],
            $data['description'],
            $data['image'] ?? null,
            $data['type'],
            $data['price'] ?? null,
            $data['condition'] ?? 'used',
        ]
        );
    }

    /**
     * Lưu ảnh sản phẩm vào DB (bảng product_images) — bền vững qua các lần
     * redeploy của Railway (filesystem ephemeral không giữ được file upload).
     */
    public function saveImage(int $productId, string $data, string $mime): void
    {
        $this->execute(
            'INSERT INTO product_images (product_id, data, mime) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE data = VALUES(data), mime = VALUES(mime)',
            [$productId, $data, $mime]
        );
    }

    /**
     * Lấy bytes ảnh + mime của một sản phẩm (dùng cho route phục vụ ảnh)
     */
    public function getImageBlob(int $productId): ?array
    {
        return $this->queryOne(
            'SELECT data, mime FROM product_images WHERE product_id = ?',
            [$productId]
        );
    }

    /**
     * Xóa HẲN sản phẩm. CASCADE tự dọn auction/conversation/wishlist/rating/ảnh.
     * Ném PDOException nếu còn ràng buộc (vd đã có giao dịch — FK RESTRICT).
     */
    public function delete(int $productId): void
    {
        $this->execute('DELETE FROM products WHERE id = ?', [$productId]);
    }

    /**
     * Đẩy tin lên đầu: cập nhật bumped_at = NOW()
     */
    public function bump(int $productId): void
    {
        $this->execute(
            'UPDATE products SET bumped_at = NOW() WHERE id = ?',
            [$productId]
        );
    }

    /**
     * Lấy thời điểm được đẩy cuối cùng của một sản phẩm
     */
    public function getLastBumped(int $productId): ?string
    {
        $row = $this->queryOne('SELECT bumped_at FROM products WHERE id = ?', [$productId]);
        return $row['bumped_at'] ?? null;
    }

    public function hasTransactions(int $productId): bool
    {
        return $this->count('SELECT COUNT(*) FROM transactions WHERE product_id = ?', [$productId]) > 0;
    }

    /**
     * Cập nhật trạng thái sản phẩm
     */
    public function updateStatus(int $id, string $status): void
    {
        $this->execute('UPDATE products SET status = ? WHERE id = ?', [$status, $id]);
    }

    /**
     * Đếm tổng sản phẩm đang active
     */
    public function countActive(): int
    {
        return $this->count('SELECT COUNT(*) FROM products WHERE status = "active"');
    }

    /**
     * Lấy sản phẩm cần kiểm duyệt (admin)
     */
    public function getPending(): array
    {
        return $this->query(
            'SELECT p.*, c.name AS category_name, u.name AS seller_name, u.email AS seller_email
             FROM products p
             JOIN categories c ON c.id = p.category_id
             JOIN users u ON u.id = p.user_id
             WHERE p.status = "pending"
               AND NOT EXISTS (SELECT 1 FROM product_moderation_queue q
                               WHERE q.product_id = p.id AND q.status = "holding")
             ORDER BY p.created_at ASC'
        );
    }

    public function getAllForAdmin(): array
    {
        return $this->query(
            'SELECT p.*, c.name AS category_name, u.name AS seller_name, u.email AS seller_email
             FROM products p
             JOIN categories c ON c.id = p.category_id
             JOIN users u ON u.id = p.user_id
             ORDER BY p.created_at DESC
             LIMIT 300'
        );
    }

    /**
     * Lấy danh sách sản phẩm để xuất dữ liệu, có hỗ trợ lọc theo ngày
     */
    public function getAllForExport(?string $fromDate = null, ?string $toDate = null): array
    {
        $sql = 'SELECT p.id, p.title, p.description, p.type, p.status, p.price, p.condition, p.created_at, 
                       c.name AS category_name, u.name AS seller_name, u.email AS seller_email
                FROM products p
                JOIN categories c ON c.id = p.category_id
                JOIN users u ON u.id = p.user_id
                WHERE 1=1';
        $params = [];
        
        if ($fromDate) {
            $sql .= ' AND DATE(p.created_at) >= ?';
            $params[] = $fromDate;
        }
        if ($toDate) {
            $sql .= ' AND DATE(p.created_at) <= ?';
            $params[] = $toDate;
        }
        $sql .= ' ORDER BY p.created_at DESC';
        
        return $this->query($sql, $params);
    }

    /**
     * Lấy các phiên đấu giá ngược đang active (cho trang chủ)
     */
    public function getActiveAuctions(int $limit = 6): array
    {
        return $this->query(
            'SELECT p.*, c.name AS category_name, u.name AS seller_name,
                    a.id AS auction_id, a.start_price, a.floor_price,
                    a.decrease_amount, a.step_minutes, a.started_at, a.status AS auction_status
             FROM products p
             JOIN categories c  ON c.id = p.category_id
             JOIN users u       ON u.id = p.user_id
             JOIN auctions a    ON a.product_id = p.id
             WHERE p.status = "active" AND a.status = "active"
             ORDER BY p.created_at DESC
             LIMIT ?',
        [$limit]
        );
    }
    /**
     * Lấy giá các sản phẩm đã bán tương tự (dùng cho AI Gợi Ý Giá - Feature #7)
     */
    public function getSimilarSoldPrices(string $keyword, int $categoryId = 0, int $limit = 10): array
    {
        $sql = 'SELECT p.price, p.title, p.condition
                FROM products p
                WHERE p.status = "sold"
                  AND p.type = "sale"
                  AND p.price > 0
                  AND (p.title LIKE ? OR p.description LIKE ?)';
        $params = ["%$keyword%", "%$keyword%"];

        if ($categoryId > 0) {
            $sql .= ' AND p.category_id = ?';
            $params[] = $categoryId;
        }
        $sql .= ' ORDER BY p.updated_at DESC LIMIT ?';
        $params[] = $limit;

        return $this->query($sql, $params);
    }

    /**
     * Lưu kết quả kiểm duyệt AI vào DB
     * (BUG-003 fix: trước đây ProductController gọi protected execute() trực tiếp)
     */
    public function updateAiReview(int $id, string $status, string $note): void
    {
        $this->execute(
            'UPDATE products SET ai_review_status = ?, ai_review_note = ? WHERE id = ?',
            [$status, $note, $id]
        );
    }

    /**
     * Same-category sale listings for price advice. Sold items carry the price they
     * actually changed hands at (latest non-cancelled transaction), others their asking price.
     *
     * @return list<array{id:int, title:string, price:int, condition:string, status:string}>
     */
    public function priceComparables(int $categoryId, int $excludeId = 0, int $limit = 300): array
    {
        $rows = $this->query(
            "SELECT p.id, p.title, p.condition, p.status,
                    COALESCE((SELECT t.amount FROM transactions t
                              WHERE t.product_id = p.id AND t.order_status <> 'cancelled'
                              ORDER BY t.id DESC LIMIT 1), p.price) AS price
             FROM products p
             WHERE p.category_id = ? AND p.id <> ? AND p.type = 'sale'
               AND p.status IN ('active', 'sold') AND p.price > 0
             ORDER BY p.updated_at DESC
             LIMIT ?",
            [$categoryId, $excludeId, $limit]
        );
        return array_map(fn (array $r): array => [
            'id' => (int)$r['id'], 'title' => (string)$r['title'], 'price' => (int)$r['price'],
            'condition' => (string)$r['condition'], 'status' => (string)$r['status'],
        ], $rows);
    }
}
