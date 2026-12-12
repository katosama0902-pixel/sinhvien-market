<?php
/**
 * Publishes listings whose AI moderation hold has ended (see ListingModerationQueue).
 *
 *   php scripts/moderation_worker.php          # one pass (cron: every minute)
 *   php scripts/moderation_worker.php --loop   # keep running, check every 15 s
 *
 * The web app also publishes due listings lazily, so this worker is optional; it
 * makes release times exact when nobody is browsing.
 */
defined('ROOT') || define('ROOT', dirname(__DIR__));
if (is_file(ROOT . '/vendor/autoload.php')) {
    require_once ROOT . '/vendor/autoload.php';
}
spl_autoload_register(static function (string $class): void {
    $map = [
        'App\\Controllers\\' => ROOT . '/app/controllers/',
        'App\\Models\\' => ROOT . '/app/models/',
        'App\\Services\\' => ROOT . '/app/services/',
        'Core\\' => ROOT . '/core/',
        'Config\\' => ROOT . '/config/',
    ];
    foreach ($map as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }
            return;
        }
    }
});

$envFile = ROOT . '/.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = explode('=', $line, 2);
        $_ENV[trim($k)] ??= trim(trim($v), "\"'");
        putenv(trim($k) . '=' . $_ENV[trim($k)]);
    }
}

$loop = in_array('--loop', $argv, true);
do {
    try {
        foreach (\App\Services\ListingModerationQueue::processDue(50) as $row) {
            echo date('H:i:s'), " #{$row['productId']} {$row['outcome']}\n";
        }
    } catch (\Throwable $e) {
        fwrite(STDERR, date('H:i:s') . ' ' . $e->getMessage() . "\n");
    }
    if ($loop) {
        sleep(15);
    }
} while ($loop);
