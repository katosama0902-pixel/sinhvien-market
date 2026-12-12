-- Special events ("sự kiện đặc biệt", e.g. School Fest): an event notice can be featured,
-- which shows it as a banner across the student site, with its date and place.
ALTER TABLE residence_notices
    ADD COLUMN is_featured TINYINT(1) NOT NULL DEFAULT 0 AFTER status,
    ADD COLUMN event_at DATETIME NULL DEFAULT NULL AFTER ends_at,
    ADD COLUMN location VARCHAR(180) NULL DEFAULT NULL AFTER event_at;

CREATE INDEX idx_residence_notices_featured ON residence_notices (is_featured, notice_type, status);
