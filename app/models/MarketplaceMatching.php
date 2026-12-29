<?php

namespace App\Models;

use Core\Model;

class MarketplaceMatching extends Model
{
    public function candidates(array $filters = [], int $limit = 500): array
    {
        $sql = 'SELECT p.id, p.title, p.description, p.image, p.type, p.price, p.`condition`,
                       p.category_id, c.name AS category_name, u.name AS seller_name,
                       u.is_student_verified AS seller_verified
                FROM products p
                JOIN categories c ON c.id = p.category_id
                JOIN users u ON u.id = p.user_id
                WHERE p.status = \'active\'';
        $params = [];
        if (($filters['categoryId'] ?? 0) > 0) {
            $sql .= ' AND p.category_id = ?';
            $params[] = (int)$filters['categoryId'];
        }
        if (($filters['priceMin'] ?? null) !== null) {
            $sql .= ' AND p.price >= ?';
            $params[] = (int)$filters['priceMin'];
        }
        if (($filters['priceMax'] ?? null) !== null) {
            $sql .= ' AND p.price <= ?';
            $params[] = (int)$filters['priceMax'];
        }
        if (($filters['condition'] ?? '') !== '') {
            $sql .= ' AND p.`condition` = ?';
            $params[] = $filters['condition'];
        }
        if (($filters['type'] ?? '') !== '') {
            $sql .= ' AND p.type = ?';
            $params[] = $filters['type'];
        }
        $sql .= ' ORDER BY p.created_at DESC, p.id DESC LIMIT ?';
        $params[] = max(1, min($limit, 1000));
        return $this->query($sql, $params);
    }

    /**
     * Active listings for smart search, with the seller's CURRENT dormitory
     * building derived from an active bed allocation (residence context).
     * Sellers without an allocation get NULL (= ngoài KTX).
     */
    public function smartCandidates(?int $excludeUserId = null, int $limit = 500, ?int $onlyProductId = null): array
    {
        $sql = "SELECT p.id, p.user_id, p.title, p.description, p.image, p.type, p.price, p.`condition`, p.created_at,
                       p.category_id, c.name AS category_name, u.name AS seller_name,
                       u.is_student_verified AS seller_verified,
                       sb.building_id AS seller_building_id, sb.building_name AS seller_building_name,
                       (pi.product_id IS NOT NULL) AS has_image,
                       -- hashed in the DB so a search never ships image blobs to PHP
                       SHA2(pi.data, 256) AS image_hash
                FROM products p
                JOIN categories c ON c.id = p.category_id
                JOIN users u ON u.id = p.user_id
                LEFT JOIN product_images pi ON pi.product_id = p.id
                LEFT JOIN (
                    SELECT a.user_id, MIN(b.id) AS building_id, MIN(b.name) AS building_name
                    FROM residence_bed_allocations a
                    JOIN residence_beds bd ON bd.id = a.bed_id
                    JOIN residence_rooms r ON r.id = bd.room_id
                    JOIN residence_floors f ON f.id = r.floor_id
                    JOIN residence_buildings b ON b.id = f.building_id
                    WHERE a.status = 'active' AND CURDATE() BETWEEN a.start_date AND a.end_date
                    GROUP BY a.user_id
                ) sb ON sb.user_id = p.user_id
                WHERE p.status = 'active'";
        $params = [];
        if ($excludeUserId !== null) {
            $sql .= ' AND p.user_id <> ?';
            $params[] = $excludeUserId;
        }
        if ($onlyProductId !== null) {
            $sql .= ' AND p.id = ?';
            $params[] = $onlyProductId;
        }
        $sql .= ' ORDER BY p.created_at DESC, p.id DESC LIMIT ?';
        $params[] = max(1, min($limit, 1000));
        return $this->query($sql, $params);
    }

    /** The user's current dormitory building (active bed allocation), or null if not in the dormitory. */
    public function currentBuildingId(int $userId): ?int
    {
        $row = $this->queryOne(
            "SELECT f.building_id FROM residence_bed_allocations a
             JOIN residence_beds bd ON bd.id = a.bed_id
             JOIN residence_rooms r ON r.id = bd.room_id
             JOIN residence_floors f ON f.id = r.floor_id
             WHERE a.user_id = ? AND a.status = 'active' AND CURDATE() BETWEEN a.start_date AND a.end_date
             ORDER BY a.start_date DESC LIMIT 1",
            [$userId]
        );
        return $row === null ? null : (int)$row['building_id'];
    }

    public function buildingName(int $buildingId): ?string
    {
        $row = $this->queryOne('SELECT name FROM residence_buildings WHERE id = ?', [$buildingId]);
        return $row === null ? null : (string)$row['name'];
    }

    /** @return array{data:string, mime:string}|null */
    public function productImage(int $productId): ?array
    {
        $row = $this->queryOne('SELECT data, mime FROM product_images WHERE product_id = ?', [$productId]);
        return $row === null ? null : ['data' => (string)$row['data'], 'mime' => (string)$row['mime']];
    }

    /**
     * All stored vectors for the given model keys in ONE query (smart search used
     * to issue one query per listing and modality). Vectors stay JSON strings so
     * the caller decodes only those whose content hash still matches.
     *
     * @param list<string> $modelKeys
     * @return array<int, array<string, array{hash:string, json:string}>> product id => model key => row
     */
    public function savedEmbeddingsFor(array $modelKeys): array
    {
        if ($modelKeys === []) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($modelKeys), '?'));
        $out = [];
        foreach ($this->query(
            "SELECT product_id, model_key, content_hash, embedding FROM marketplace_product_embeddings
             WHERE model_key IN ({$marks})",
            array_values($modelKeys)
        ) as $row) {
            $out[(int)$row['product_id']][(string)$row['model_key']] = [
                'hash' => (string)$row['content_hash'], 'json' => (string)$row['embedding'],
            ];
        }
        return $out;
    }

    public function savedEmbedding(int $productId, string $modelKey, string $contentHash): ?array
    {
        $row = $this->queryOne(
            'SELECT embedding FROM marketplace_product_embeddings
             WHERE product_id = ? AND model_key = ? AND content_hash = ?',
            [$productId, $modelKey, $contentHash]
        );
        if ($row === null) {
            return null;
        }
        $vector = json_decode((string)$row['embedding'], true);
        return is_array($vector) ? $vector : null;
    }

    /**
     * Every stored image vector of a model with the listing's seller, for duplicate-photo
     * screening (all statuses: a photo reused from a sold or rejected listing counts too).
     * @return array<int, array{vector:array<float>, sellerId:int}>
     */
    public function imageVectorsWithSellers(string $modelKey, int $excludeProductId = 0): array
    {
        $out = [];
        foreach ($this->query(
            'SELECT e.product_id, e.embedding, p.user_id FROM marketplace_product_embeddings e
             JOIN products p ON p.id = e.product_id
             WHERE e.model_key = ? AND e.product_id <> ?',
            [$modelKey, $excludeProductId]
        ) as $row) {
            $vector = json_decode((string)$row['embedding'], true);
            if (is_array($vector)) {
                $out[(int)$row['product_id']] = ['vector' => $vector, 'sellerId' => (int)$row['user_id']];
            }
        }
        return $out;
    }

    public function saveEmbedding(int $productId, string $modelKey, array $embedding, string $contentHash): void
    {
        $this->execute(
            'INSERT INTO marketplace_product_embeddings (product_id, model_key, embedding, content_hash)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE embedding = VALUES(embedding), content_hash = VALUES(content_hash)',
            [$productId, $modelKey, json_encode($embedding, JSON_THROW_ON_ERROR), $contentHash]
        );
    }

    public function saveEvaluation(array $evaluation, int $actorId): int
    {
        return $this->insert(
            'INSERT INTO marketplace_matching_evaluations
                (query_text, relevant_product_ids, result_product_ids, precision_at_5, recall_at_5,
                 mrr_at_5, ndcg_at_5, model_key, evaluated_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $evaluation['queryText'],
                json_encode($evaluation['relevantProductIds'], JSON_THROW_ON_ERROR),
                json_encode($evaluation['resultProductIds'], JSON_THROW_ON_ERROR),
                $evaluation['metrics']['precisionAt5'],
                $evaluation['metrics']['recallAt5'],
                $evaluation['metrics']['mrrAt5'],
                $evaluation['metrics']['ndcgAt5'],
                $evaluation['modelKey'],
                $actorId,
            ]
        );
    }

    public function productIdsExist(array $productIds): bool
    {
        if ($productIds === []) {
            return false;
        }
        $marks = implode(',', array_fill(0, count($productIds), '?'));
        return $this->count(
            "SELECT COUNT(*) FROM products WHERE id IN ({$marks})",
            $productIds
        ) === count(array_unique($productIds));
    }

    public function evaluations(int $limit = 100): array
    {
        $rows = $this->query(
            'SELECT e.*, u.name AS evaluator_name FROM marketplace_matching_evaluations e
             JOIN users u ON u.id = e.evaluated_by ORDER BY e.id DESC LIMIT ?',
            [max(1, min(200, $limit))]
        );
        foreach ($rows as &$row) {
            $row['relevant_product_ids'] = json_decode((string)$row['relevant_product_ids'], true) ?: [];
            $row['result_product_ids'] = json_decode((string)$row['result_product_ids'], true) ?: [];
        }
        unset($row);
        return $rows;
    }

    /**
     * Same-category listings in a price band, for the shopping chatbox's "giá tương tự /
     * nhỉnh hơn" comparisons. Seller identity only (name, verification): no building.
     * @param list<int> $excludeIds
     */
    public function priceBand(int $categoryId, int $min, int $max, array $excludeIds, ?int $excludeUserId, int $limit = 8): array
    {
        $sql = "SELECT p.id, p.user_id, p.title, p.type, p.price, p.`condition`, p.category_id, c.name AS category_name,
                       u.name AS seller_name, u.is_student_verified AS seller_verified,
                       (pi.product_id IS NOT NULL) AS has_image
                FROM products p
                JOIN categories c ON c.id = p.category_id
                JOIN users u ON u.id = p.user_id
                LEFT JOIN product_images pi ON pi.product_id = p.id
                WHERE p.status = 'active' AND p.type = 'sale' AND p.category_id = ? AND p.price BETWEEN ? AND ?";
        $params = [$categoryId, $min, $max];
        if ($excludeUserId !== null) {
            $sql .= ' AND p.user_id <> ?';
            $params[] = $excludeUserId;
        }
        $excludeIds = array_values(array_unique(array_map('intval', $excludeIds)));
        if ($excludeIds !== []) {
            $sql .= ' AND p.id NOT IN (' . implode(',', array_fill(0, count($excludeIds), '?')) . ')';
            array_push($params, ...$excludeIds);
        }
        $sql .= ' ORDER BY p.price ASC, p.id DESC LIMIT ?';
        $params[] = max(1, min($limit, 20));
        return $this->query($sql, $params);
    }

    /**
     * Public trust signals for sellers shown by the chatbox: visible-rating average and count,
     * completed sales, join date. Deliberately nothing about where the seller lives.
     * @param list<int> $sellerIds
     * @return array<int, array{rating:float, ratingCount:int, soldCount:int, memberSince:?string}>
     */
    public function sellerStats(array $sellerIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $sellerIds))));
        if ($ids === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $rows = $this->query(
            "SELECT u.id, u.created_at,
                    (SELECT ROUND(AVG(r.stars), 1) FROM ratings r WHERE r.ratee_id = u.id AND r.status = 'visible') AS rating,
                    (SELECT COUNT(*) FROM ratings r WHERE r.ratee_id = u.id AND r.status = 'visible') AS rating_count,
                    (SELECT COUNT(*) FROM transactions t WHERE t.seller_id = u.id AND t.order_status = 'completed') AS sold_count
             FROM users u WHERE u.id IN ($in)",
            $ids
        );
        $out = [];
        foreach ($rows as $row) {
            $out[(int)$row['id']] = [
                'rating' => (float)($row['rating'] ?? 0),
                'ratingCount' => (int)$row['rating_count'],
                'soldCount' => (int)$row['sold_count'],
                'memberSince' => $row['created_at'] ?? null,
            ];
        }
        return $out;
    }
}
