-- Giao dịch theo bán kính & điểm hẹn an toàn. Additive; apply after the KTX migrations.
-- Building coordinates locate sellers by the dorm building they verifiably live in
-- (no personal GPS is stored). Meeting points are public places on campus.

ALTER TABLE `residence_buildings`
    ADD COLUMN `latitude` DECIMAL(9,6) NULL DEFAULT NULL AFTER `address`,
    ADD COLUMN `longitude` DECIMAL(9,6) NULL DEFAULT NULL AFTER `latitude`;

CREATE TABLE IF NOT EXISTS `campus_meeting_points` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(120) NOT NULL,
    `kind` ENUM('library', 'canteen', 'gate', 'hall', 'other') NOT NULL DEFAULT 'other',
    `latitude` DECIMAL(9,6) NOT NULL,
    `longitude` DECIMAL(9,6) NOT NULL,
    `open_time` TIME NULL DEFAULT NULL,
    `close_time` TIME NULL DEFAULT NULL,
    `has_camera` TINYINT(1) NOT NULL DEFAULT 0,
    `has_guard` TINYINT(1) NOT NULL DEFAULT 0,
    `note` VARCHAR(255) NULL DEFAULT NULL,
    `active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_meeting_points_active` (`active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
