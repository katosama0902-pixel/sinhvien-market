-- AI moderation hold: a listing the first AI pass found clean is not published at
-- once. It waits in this queue for its review window (fast 1–3 min, slow 3–5 min)
-- while a second, local pass runs; then it goes live (or to the admin queue).
CREATE TABLE IF NOT EXISTS `product_moderation_queue` (
    `product_id` INT UNSIGNED NOT NULL,
    `track` ENUM('fast', 'slow') NOT NULL,
    `status` ENUM('holding', 'released', 'escalated', 'rejected') NOT NULL DEFAULT 'holding',
    `release_at` DATETIME NOT NULL,
    `reasons` VARCHAR(255) NULL DEFAULT NULL,
    `result_note` VARCHAR(500) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `processed_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`product_id`),
    KEY `idx_moderation_queue_due` (`status`, `release_at`),
    CONSTRAINT `fk_moderation_queue_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
