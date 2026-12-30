<?php

namespace App\Models;

use Core\Model;

/**
 * Notification Model — Quản lý thông báo in-app
 */
class Notification extends Model
{
    /**
     * Tạo một thông báo mới cho user
     */
    public function create(int $userId, string $type, string $title, string $body = '', string $link = ''): int
    {
        return $this->insert(
            'INSERT INTO notifications (user_id, type, title, body, link) VALUES (?, ?, ?, ?, ?)',
            [$userId, $type, $title, $body ?: null, self::appPath($link)]
        );
    }

    /**
     * Turn a stored notification link into a same-site Next.js path.
     *
     * Older rows hold absolute PHP-era URLs built from APP_URL (for example
     * http://localhost:8080/sinhvien-market/chat/show?id=5), which point at a
     * developer machine and a route Next.js does not serve. This drops the
     * scheme, host and APP_URL base path, then maps legacy PHP routes to
     * their Next.js page (/chat/5). Returns null when there is nothing to open.
     */
    public static function appPath(?string $link): ?string
    {
        $link = trim((string)$link);
        if ($link === '' || $link === '#') {
            return null;
        }

        $parts = parse_url($link);
        if ($parts === false) {
            return null;
        }
        $path = (string)($parts['path'] ?? '/');
        $fragment = isset($parts['fragment']) ? '#' . $parts['fragment'] : '';
        parse_str((string)($parts['query'] ?? ''), $query);

        foreach ([$_ENV['APP_URL'] ?? '', '/sinhvien-market'] as $base) {
            $basePath = rtrim((string)(parse_url((string)$base, PHP_URL_PATH) ?? ''), '/');
            if ($basePath !== '' && ($path === $basePath || str_starts_with($path, $basePath . '/'))) {
                $path = substr($path, strlen($basePath)) ?: '/';
                break;
            }
        }
        if (!str_starts_with($path, '/')) {
            $path = '/' . $path;
        }

        $target = \Core\LegacyPageRedirects::targetPath(trim($path, '/'), $query);
        if ($target !== null) {
            return \Core\LegacyPageRedirects::location($target, $query) . $fragment;
        }

        $queryString = http_build_query($query);
        return $path . ($queryString === '' ? '' : '?' . $queryString) . $fragment;
    }

    /**
     * Lấy danh sách thông báo của user (mới nhất trước, giới hạn 50)
     */
    public function getByUser(int $userId, int $limit = 50): array
    {
        return $this->query(
            'SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT ?',
            [$userId, $limit]
        );
    }

    /**
     * Đếm số thông báo chưa đọc (dùng cho badge trên navbar)
     */
    public function countUnread(int $userId): int
    {
        return $this->count(
            'SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0',
            [$userId]
        );
    }

    /**
     * Đánh dấu một thông báo là đã đọc
     */
    public function markRead(int $notifId, int $userId): void
    {
        $this->execute(
            'UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?',
            [$notifId, $userId]
        );
    }

    /**
     * Đánh dấu tất cả thông báo của user là đã đọc
     */
    public function markAllRead(int $userId): void
    {
        $this->execute(
            'UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0',
            [$userId]
        );
    }
}
