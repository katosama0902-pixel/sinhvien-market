<?php

namespace App\Models;

use Core\Model;

class ResidenceNotice extends Model
{
    /** Unix time of the event banner's last change, or NULL when the notice has none. */
    private const BANNER_VERSION = '(SELECT UNIX_TIMESTAMP(b.updated_at) FROM residence_event_banners b WHERE b.notice_id = n.id)';

    /**
     * Rules exposed to the local assistant. Select only rule content, never author
     * identity or other resident data, and apply the same audience filter as notices.
     */
    public function activeRulesForAssistant(?int $userId): array
    {
        $sql = "SELECT n.id, n.title, n.body
                FROM residence_notices n
                WHERE n.notice_type = 'rule' AND n.status = 'published'
                  AND (n.starts_at IS NULL OR n.starts_at <= CURRENT_TIMESTAMP)
                  AND (n.ends_at IS NULL OR n.ends_at >= CURRENT_TIMESTAMP)";
        $params = [];
        if ($userId !== null) {
            $sql .= " AND (n.audience = 'all' OR EXISTS (
                SELECT 1 FROM residence_contracts rc
                WHERE rc.user_id = ? AND rc.status = 'active'
                  AND rc.start_date <= CURRENT_DATE AND rc.end_date >= CURRENT_DATE
            ))";
            $params[] = $userId;
        }
        $sql .= ' ORDER BY n.id DESC LIMIT 100';
        return $this->query($sql, $params);
    }

    public function list(bool $includeArchived = false, ?int $userId = null): array
    {
        $sql = 'SELECT n.*, u.name AS author_name, ' . self::BANNER_VERSION . ' AS banner_version
                FROM residence_notices n
                JOIN users u ON u.id = n.created_by';
        if (!$includeArchived) {
            $sql .= " WHERE n.status = 'published'
                      AND (n.starts_at IS NULL OR n.starts_at <= CURRENT_TIMESTAMP)
                      AND (n.ends_at IS NULL OR n.ends_at >= CURRENT_TIMESTAMP)";
        }
        if ($userId !== null) {
            $sql .= ($includeArchived ? ' WHERE ' : ' AND ')
                . "(n.audience = 'all' OR EXISTS (
                    SELECT 1 FROM residence_contracts rc
                    WHERE rc.user_id = ? AND rc.status = 'active'
                      AND rc.start_date <= CURRENT_DATE AND rc.end_date >= CURRENT_DATE
                ))";
            $params = [$userId];
        } else {
            $params = [];
        }
        $sql .= ' ORDER BY COALESCE(n.starts_at, n.created_at) DESC, n.id DESC';
        return $this->query($sql, $params);
    }

    public function create(
        string $type,
        string $title,
        string $body,
        string $audience,
        ?string $startsAt,
        ?string $endsAt,
        int $createdBy,
        bool $featured = false,
        ?string $eventAt = null,
        ?string $location = null
    ): int {
        return $this->insert(
            "INSERT INTO residence_notices
                (notice_type, title, body, audience, starts_at, ends_at, event_at, location, status, is_featured, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'published', ?, ?)",
            [$type, $title, $body, $audience, $startsAt, $endsAt, $eventAt, $location, $featured ? 1 : 0, $createdBy]
        );
    }

    /**
     * Special events shown as a banner to everyone (guests included): published, featured,
     * for all students, inside their display window and not over for more than a day.
     * Only event content, never the author.
     */
    public function featuredEvents(int $limit = 3): array
    {
        return $this->query(
            "SELECT n.id, n.title, n.body, n.event_at, n.location, n.starts_at, n.ends_at, " . self::BANNER_VERSION . " AS banner_version
             FROM residence_notices n
             WHERE n.notice_type = 'event' AND n.status = 'published' AND n.is_featured = 1 AND n.audience = 'all'
               AND (n.starts_at IS NULL OR n.starts_at <= CURRENT_TIMESTAMP)
               AND (n.ends_at IS NULL OR n.ends_at >= CURRENT_TIMESTAMP)
               AND (n.event_at IS NULL OR n.event_at >= CURRENT_TIMESTAMP - INTERVAL 1 DAY)
             ORDER BY n.event_at IS NULL, n.event_at, n.id DESC
             LIMIT " . max(1, min(10, $limit))
        );
    }

    /** A notice by id (no author data), or null. */
    public function find(int $id): ?array
    {
        return $this->queryOne(
            'SELECT id, notice_type, status, is_featured, audience FROM residence_notices WHERE id = ?',
            [$id]
        );
    }

    /** @param array{data:string, mime:string, width:int, height:int} $image */
    public function saveBanner(int $noticeId, array $image, int $updatedBy): void
    {
        $this->execute(
            'INSERT INTO residence_event_banners (notice_id, data, mime, width, height, updated_by)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE data = VALUES(data), mime = VALUES(mime), width = VALUES(width),
                 height = VALUES(height), updated_by = VALUES(updated_by), updated_at = CURRENT_TIMESTAMP',
            [$noticeId, $image['data'], $image['mime'], $image['width'], $image['height'], $updatedBy]
        );
    }

    public function deleteBanner(int $noticeId): bool
    {
        return $this->execute('DELETE FROM residence_event_banners WHERE notice_id = ?', [$noticeId]) > 0;
    }

    /**
     * Banner bytes of a featured event. Published events are public (like the banner list);
     * archived ones only for the dorm managers.
     *
     * @return array{data:string, mime:string}|null
     */
    public function banner(int $noticeId, bool $includeArchived): ?array
    {
        $row = $this->queryOne(
            "SELECT b.data, b.mime FROM residence_event_banners b
             JOIN residence_notices n ON n.id = b.notice_id
             WHERE b.notice_id = ? AND n.notice_type = 'event' AND n.is_featured = 1 AND n.audience = 'all'"
                . ($includeArchived ? '' : " AND n.status = 'published'"),
            [$noticeId]
        );
        return $row ? ['data' => (string)$row['data'], 'mime' => (string)$row['mime']] : null;
    }

    public function archive(int $id): bool
    {
        return $this->execute(
            "UPDATE residence_notices SET status = 'archived' WHERE id = ? AND status = 'published'",
            [$id]
        ) > 0;
    }
}
