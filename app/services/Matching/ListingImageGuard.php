<?php

namespace App\Services\Matching;

use App\Models\MarketplaceMatching;

/**
 * Runs ImageScreening on a newly uploaded listing photo.
 *
 * The image vector is the same one AI search needs: it is computed here, at upload, and
 * stored under the same model key and content hash (sha256 of the stored image bytes),
 * so indexing on approval reuses it instead of embedding the photo again.
 * Prototype text vectors are embedded once and cached in storage/cache.
 */
final class ListingImageGuard
{
    public function __construct(
        private readonly GeminiEmbeddingService $gemini = new GeminiEmbeddingService(),
        private readonly MarketplaceMatching $model = new MarketplaceMatching(),
        private readonly ?string $cacheDir = null,
    ) {
    }

    /** @return array{flags:list<array{code:string, text:string}>, duplicateOf:?int, concept:?string, scores:array<string,float>}|null null = embedding unavailable */
    public function screen(int $productId, int $sellerId, string $image, string $mime): ?array
    {
        if (!$this->gemini->available()) {
            return null;
        }
        $vector = $this->gemini->embedImage($image, $mime);
        if ($vector === null) {
            return null;
        }
        $key = $this->gemini->modelKey() . ':image';
        $this->model->saveEmbedding($productId, $key, $vector, hash('sha256', $image));
        $others = $this->model->imageVectorsWithSellers($key, $productId);
        [$restricted, $ordinary] = $this->prototypes() ?? [[], []];
        return ImageScreening::screen($vector, $sellerId, $others, $restricted, $ordinary);
    }

    /** @return array{0:array<string,array<float>>, 1:list<array<float>>}|null */
    private function prototypes(): ?array
    {
        $texts = ['restricted' => array_map(fn (array $c) => $c[1], ImageScreening::RESTRICTED), 'ordinary' => ImageScreening::ORDINARY];
        $dir = $this->cacheDir ?? (defined('ROOT') ? ROOT : dirname(__DIR__, 3)) . '/storage/cache';
        $file = sprintf('%s/image-screening-%s-%s.json', $dir,
            preg_replace('/[^a-z0-9.-]/i', '_', $this->gemini->modelKey()), substr(hash('sha256', json_encode($texts)), 0, 12));
        if (is_file($file)) {
            $cached = json_decode((string)file_get_contents($file), true);
            if (is_array($cached) && isset($cached['restricted'], $cached['ordinary'])) {
                return [$cached['restricted'], $cached['ordinary']];
            }
        }
        $restricted = [];
        foreach ($texts['restricted'] as $code => $text) {
            $v = $this->gemini->embedText($text, 'RETRIEVAL_QUERY');
            if ($v === null) {
                return null;
            }
            $restricted[$code] = $v;
        }
        $ordinary = [];
        foreach ($texts['ordinary'] as $text) {
            $v = $this->gemini->embedText($text, 'RETRIEVAL_QUERY');
            if ($v === null) {
                return null;
            }
            $ordinary[] = $v;
        }
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($file, json_encode(['restricted' => $restricted, 'ordinary' => $ordinary]));
        return [$restricted, $ordinary];
    }
}
