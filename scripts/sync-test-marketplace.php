<?php

/**
 * Bring an already seeded test database up to date with database/demo/test-marketplace:
 *
 *   php scripts/sync-test-marketplace.php --database=NAME --confirm=NAME
 *
 * - attaches the dataset photo to every test listing that still has none
 *   (matched by seller e-mail + title; a listing that already has a photo is left alone);
 * - inserts listings that were added to listings.json after the database was seeded;
 * - attaches photos to the three sample products of database/schema.sql
 *   (baseline-images.json, matched by title).
 *
 * Safe to run again: a second run changes nothing. Needs the test accounts of
 * seed-test-marketplace.php; refuses production and unconfirmed database names.
 * Photo credits: database/demo/test-marketplace/ATTRIBUTION.json.
 */

declare(strict_types=1);

define('ROOT', dirname(__DIR__));
define('CONFIG_PATH', ROOT . '/config');
require_once CONFIG_PATH . '/Database.php';

use Config\Database;

$opts = getopt('', ['database:', 'confirm:']);
$target = (string)($opts['database'] ?? '');
if ($target === '' || ($opts['confirm'] ?? '') !== $target) {
    fwrite(STDERR, "Usage: php scripts/sync-test-marketplace.php --database=NAME --confirm=NAME\n");
    exit(2);
}
if ((getenv('APP_ENV') ?: '') === 'production') {
    fwrite(STDERR, "Refusing to change test data in production.\n");
    exit(2);
}
$pdo = Database::getInstance();
if ((string)$pdo->query('SELECT DATABASE()')->fetchColumn() !== $target) {
    fwrite(STDERR, "Connected database does not match --database=$target. Check DB_NAME.\n");
    exit(2);
}

$dir = ROOT . '/database/demo/test-marketplace';
$read = static fn (string $file): array
    => json_decode((string)file_get_contents("$dir/$file"), true, 512, JSON_THROW_ON_ERROR);
$accounts = $read('accounts.json');
$listings = $read('listings.json');
$baseline = is_file("$dir/baseline-images.json") ? $read('baseline-images.json') : [];

$userId = $pdo->prepare('SELECT id FROM users WHERE email = ?');
$ids = [];
foreach ($accounts as $a) {
    $userId->execute([$a['email']]);
    $id = (int)$userId->fetchColumn();
    if ($id === 0) {
        fwrite(STDERR, "Test account {$a['email']} not found. Run scripts/seed-test-marketplace.php first.\n");
        exit(2);
    }
    $ids[$a['key']] = $id;
}

$photo = static function (?string $image) use ($dir): ?string {
    $path = $image ? "$dir/images/$image" : '';
    return $path !== '' && is_file($path) ? (string)file_get_contents($path) : null;
};
$hasPhoto = $pdo->prepare(
    "SELECT (p.image IS NOT NULL AND p.image <> '') OR EXISTS (SELECT 1 FROM product_images i WHERE i.product_id = p.id)
       FROM products p WHERE p.id = ?"
);
$findOwn = $pdo->prepare('SELECT id FROM products WHERE user_id = ? AND title = ? ORDER BY id LIMIT 1');
$findAny = $pdo->prepare('SELECT id FROM products WHERE title = ? ORDER BY id');
$attach = static function (int $productId, string $data) use ($pdo): void {
    $pdo->prepare('INSERT INTO product_images (product_id, data, mime) VALUES (?, ?, ?)')
        ->execute([$productId, $data, 'image/jpeg']);
    $pdo->prepare("UPDATE products SET image = 'db' WHERE id = ?")->execute([$productId]);
};
$needsPhoto = static function (int $productId) use ($hasPhoto): bool {
    $hasPhoto->execute([$productId]);
    return !(bool)$hasPhoto->fetchColumn();
};

$added = $attached = $baselineAttached = 0;
$pdo->beginTransaction();
try {
    foreach ($listings as $l) {
        $data = $photo($l['image'] ?? null);
        $findOwn->execute([$ids[$l['s']], $l['t']]);
        $productId = (int)$findOwn->fetchColumn();
        if ($productId === 0) {
            $pdo->prepare(
                "INSERT INTO products (user_id, category_id, title, description, image, type, status, price, `condition`, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, 'active', ?, ?, DATE_SUB(NOW(), INTERVAL ? HOUR))"
            )->execute([$ids[$l['s']], $l['c'], $l['t'], $l['d'], null, $l['ty'], $l['p'], $l['cond'], random_int(1, 7 * 24)]);
            $productId = (int)$pdo->lastInsertId();
            $added++;
            if ($data !== null) {
                $attach($productId, $data);
            }
            continue;
        }
        if ($data !== null && $needsPhoto($productId)) {
            $attach($productId, $data);
            $attached++;
        }
    }
    foreach ($baseline as $b) {
        $data = $photo($b['image'] ?? null);
        if ($data === null) {
            continue;
        }
        $findAny->execute([$b['title']]);
        foreach ($findAny->fetchAll(PDO::FETCH_COLUMN) as $productId) {
            if ($needsPhoto((int)$productId)) {
                $attach((int)$productId, $data);
                $baselineAttached++;
            }
        }
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}

fwrite(STDOUT, sprintf(
    "[%s] %d new listings, %d photos attached to existing test listings, %d to schema.sql sample products.\n",
    $target, $added, $attached, $baselineAttached
));
