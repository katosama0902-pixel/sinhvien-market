-- Banner image of a special event ("sự kiện đặc biệt", e.g. School Fest), shown on the
-- announcements page, the site-wide event strip and the home page slider.
-- Kept in its own table so notice lists never load image bytes.
CREATE TABLE IF NOT EXISTS residence_event_banners (
    notice_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    data MEDIUMBLOB NOT NULL,
    mime VARCHAR(20) NOT NULL,
    width SMALLINT UNSIGNED NOT NULL,
    height SMALLINT UNSIGNED NOT NULL,
    updated_by BIGINT UNSIGNED NULL DEFAULT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_event_banner_notice FOREIGN KEY (notice_id) REFERENCES residence_notices (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
