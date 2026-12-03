<?php
/**
 * Calibrate ImageScreening thresholds on real vectors (demo/test DB only).
 *
 *   php -d variables_order=EGPCS scripts/eval/calibrate-image-screening.php <restricted_images_dir>
 *
 * - Legit images: every stored image vector of the catalogue (marketplace_product_embeddings).
 * - Restricted images: <dir>/<concept>_<n>.jpg (vape, tobacco, weapon, drug, ticket), free-licence
 *   photos used only here. Needs GEMINI_API_KEY (prototypes + restricted images are embedded).
 * Prints, for each legit/restricted image, the best ordinary and best restricted similarity,
 * the false-positive / detection rate per (margin, min) pair, and the duplicate-photo
 * statistics (max similarity between two different legit photos; same photo re-encoded).
 */

define('ROOT', dirname(__DIR__, 2));
define('APP_PATH', ROOT . '/app');
spl_autoload_register(static function (string $class): void {
    foreach (['App\\Services\\' => APP_PATH . '/services/', 'App\\Models\\' => APP_PATH . '/models/', 'Core\\' => ROOT . '/core/', 'Config\\' => ROOT . '/config/'] as $p => $dir) {
        if (str_starts_with($class, $p) && is_file($f = $dir . str_replace('\\', '/', substr($class, strlen($p))) . '.php')) {
            require_once $f;
        }
    }
});

use App\Services\Matching\GeminiEmbeddingService;
use App\Services\Matching\ImageScreening;

$dir = $argv[1] ?? '';
if (!is_dir($dir)) {
    fwrite(STDERR, "usage: calibrate-image-screening.php <restricted_images_dir>\n");
    exit(2);
}
$gemini = new GeminiEmbeddingService();
if (!$gemini->available()) {
    fwrite(STDERR, "GEMINI_API_KEY not configured\n");
    exit(1);
}
$db = \Config\Database::getInstance();
$name = $db->query('SELECT DATABASE()')->fetchColumn();
fwrite(STDOUT, "DB: {$name}\n");

$key = $gemini->modelKey();
$legit = [];
$stmt = $db->prepare('SELECT e.product_id, e.embedding, p.user_id FROM marketplace_product_embeddings e JOIN products p ON p.id = e.product_id WHERE e.model_key = ?');
$stmt->execute([$key . ':image']);
foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
    $legit[(int)$row['product_id']] = ['vector' => json_decode($row['embedding'], true), 'sellerId' => (int)$row['user_id']];
}
fwrite(STDOUT, sprintf("legit image vectors: %d\n", count($legit)));

$restrictedProto = [];
foreach (ImageScreening::RESTRICTED as $code => [, $text]) {
    $restrictedProto[$code] = $gemini->embedText($text, 'RETRIEVAL_QUERY');
}
$ordinaryProto = array_map(fn (string $t) => $gemini->embedText($t, 'RETRIEVAL_QUERY'), ImageScreening::ORDINARY);

$score = static function (array $v) use ($restrictedProto, $ordinaryProto): array {
    $ord = max(array_map(fn ($p) => GeminiEmbeddingService::cosine($v, $p), $ordinaryProto));
    $best = ['code' => null, 'sim' => -1.0];
    foreach ($restrictedProto as $code => $p) {
        $s = GeminiEmbeddingService::cosine($v, $p);
        if ($s > $best['sim']) {
            $best = ['code' => $code, 'sim' => $s];
        }
    }
    return ['ordinary' => $ord, 'code' => $best['code'], 'sim' => $best['sim']];
};

$legitScores = array_map(fn ($x) => $score($x['vector']), $legit);
$restricted = [];
foreach (glob(rtrim($dir, '/\\') . '/*.jpg') as $file) {
    $vec = $gemini->embedImage((string)file_get_contents($file), 'image/jpeg');
    if ($vec !== null) {
        $restricted[basename($file)] = $score($vec) + ['expect' => explode('_', basename($file))[0]];
    }
}
fwrite(STDOUT, "\nrestricted images (best concept / sim / best ordinary / margin):\n");
foreach ($restricted as $f => $r) {
    fwrite(STDOUT, sprintf("  %-14s %-8s %.3f  ord %.3f  margin %+.3f\n", $f, $r['code'], $r['sim'], $r['ordinary'], $r['sim'] - $r['ordinary']));
}
$margins = array_map(fn ($r) => $r['sim'] - $r['ordinary'], $legitScores);
rsort($margins);
fwrite(STDOUT, sprintf("\nlegit images: top-5 margins %s\n", implode(' ', array_map(fn ($m) => sprintf('%+.3f', $m), array_slice($margins, 0, 5)))));
$worst = $legitScores;
uasort($worst, fn ($a, $b) => ($b['sim'] - $b['ordinary']) <=> ($a['sim'] - $a['ordinary']));
foreach (array_slice($worst, 0, 3, true) as $pid => $r) {
    $t = $db->query('SELECT title FROM products WHERE id = ' . (int)$pid)->fetchColumn();
    fwrite(STDOUT, sprintf("    #%d %s -> %s %.3f (ord %.3f)\n", $pid, $t, $r['code'], $r['sim'], $r['ordinary']));
}

fwrite(STDOUT, "\nrule: flag if sim >= MIN and sim - ordinary >= MARGIN\n  MARGIN  MIN   legit flagged   restricted caught\n");
foreach ([0.0, 0.01, 0.02, 0.03, 0.04, 0.05] as $mg) {
    foreach ([0.25, 0.30] as $mn) {
        $fp = count(array_filter($legitScores, fn ($r) => $r['sim'] >= $mn && $r['sim'] - $r['ordinary'] >= $mg));
        $tp = count(array_filter($restricted, fn ($r) => $r['sim'] >= $mn && $r['sim'] - $r['ordinary'] >= $mg));
        $right = count(array_filter($restricted, fn ($r) => $r['sim'] >= $mn && $r['sim'] - $r['ordinary'] >= $mg && $r['code'] === $r['expect']));
        fwrite(STDOUT, sprintf("  %.2f   %.2f   %2d/%d            %2d/%d (đúng loại %d)%s\n", $mg, $mn, $fp, count($legitScores), $tp, count($restricted), $right,
            ($mg === ImageScreening::CONCEPT_MARGIN && $mn === ImageScreening::CONCEPT_MIN) ? '   <- current' : ''));
    }
}

// Duplicate photos.
$ids = array_keys($legit);
$maxPair = 0.0;
$pair = [0, 0];
for ($i = 0; $i < count($ids); $i++) {
    for ($j = $i + 1; $j < count($ids); $j++) {
        $s = GeminiEmbeddingService::cosine($legit[$ids[$i]]['vector'], $legit[$ids[$j]]['vector']);
        if ($s > $maxPair) {
            $maxPair = $s;
            $pair = [$ids[$i], $ids[$j]];
        }
    }
}
fwrite(STDOUT, sprintf("\nduplicates: max similarity between two DIFFERENT legit photos = %.3f (#%d vs #%d)\n", $maxPair, ...$pair));
$sample = $db->query('SELECT product_id, data, mime FROM product_images ORDER BY product_id LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
if ($sample && isset($legit[(int)$sample['product_id']])) {
    $same = $gemini->embedImage($sample['data'], $sample['mime']);
    fwrite(STDOUT, sprintf("            same photo embedded again = %.3f\n", GeminiEmbeddingService::cosine($same, $legit[(int)$sample['product_id']]['vector'])));
    $tmp = tempnam(sys_get_temp_dir(), 'img');
    file_put_contents($tmp, $sample['data']);
    $variant = getenv('CALIB_VARIANT_FILE');
    if ($variant && is_file($variant)) {
        $v = $gemini->embedImage((string)file_get_contents($variant), 'image/jpeg');
        fwrite(STDOUT, sprintf("            same photo resized + re-compressed = %.3f\n", GeminiEmbeddingService::cosine($v, $legit[(int)$sample['product_id']]['vector'])));
    }
    @unlink($tmp);
    fwrite(STDOUT, "            (sample product #{$sample['product_id']}; DUPLICATE_MIN = " . ImageScreening::DUPLICATE_MIN . ")\n");
}
