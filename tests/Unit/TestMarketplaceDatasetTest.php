<?php

namespace Tests\Unit;

use App\Services\LocalContentPolicy;
use PHPUnit\Framework\TestCase;

/**
 * The demo dataset (database/demo/test-marketplace) must stay complete: every listing has a
 * light JPEG photo, every photo is credited, and no listing would be refused by moderation.
 */
final class TestMarketplaceDatasetTest extends TestCase
{
    private const DIR = __DIR__ . '/../../database/demo/test-marketplace';

    /** @return list<array<string, mixed>> */
    private static function json(string $file): array
    {
        return json_decode((string)file_get_contents(self::DIR . '/' . $file), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return list<string> */
    private static function images(): array
    {
        $images = array_map(fn (array $l): ?string => $l['image'] ?? null, self::json('listings.json'));
        foreach (self::json('baseline-images.json') as $b) {
            $images[] = $b['image'];
        }
        return $images;
    }

    public function testEveryListingAndSampleProductHasASmallJpegPhoto(): void
    {
        foreach (self::images() as $i => $image) {
            $this->assertNotEmpty($image, "item #$i has no photo");
            $path = self::DIR . '/images/' . $image;
            $this->assertFileExists($path);
            $info = getimagesize($path);
            $this->assertSame(IMAGETYPE_JPEG, $info[2] ?? null, "$image is not a JPEG");
            $this->assertGreaterThanOrEqual(400, max($info[0], $info[1]), "$image is too small");
            $this->assertLessThanOrEqual(250 * 1024, filesize($path), "$image is too heavy for a listing photo");
        }
    }

    public function testEveryPhotoIsCreditedWithItsLicence(): void
    {
        $credits = [];
        foreach (self::json('ATTRIBUTION.json') as $a) {
            $credits[$a['image']] = $a;
        }
        foreach (array_filter(self::images()) as $image) {
            $this->assertArrayHasKey($image, $credits, "$image has no ATTRIBUTION.json entry");
            $this->assertNotSame('', trim((string)$credits[$image]['license']));
            $this->assertNotSame('', trim((string)$credits[$image]['author']));
            if ($credits[$image]['file'] !== null) {
                $this->assertStringStartsWith('https://commons.wikimedia.org/', (string)$credits[$image]['page']);
            }
        }
    }

    public function testListingsReferToKnownSellersAndPassTheContentPolicy(): void
    {
        $sellers = array_column(self::json('accounts.json'), 'key');
        $titles = [];
        foreach (self::json('listings.json') as $l) {
            $this->assertContains($l['s'], $sellers);
            $this->assertContains($l['ty'], ['sale', 'exchange', 'auction']);
            $this->assertContains($l['cond'], ['new', 'like_new', 'used', 'worn']);
            $this->assertSame($l['ty'] === 'exchange', $l['p'] === null, "{$l['t']}: price must be empty only for exchanges");
            $this->assertSame('safe', LocalContentPolicy::check($l['t'], $l['d'])['status'], $l['t']);
            $titles[] = $l['s'] . '|' . $l['t'];
        }
        // sync-test-marketplace.php matches listings by seller + title.
        $this->assertSame(count($titles), count(array_unique($titles)));
    }
}
