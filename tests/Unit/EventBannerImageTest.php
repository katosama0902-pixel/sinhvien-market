<?php

namespace Tests\Unit;

use App\Services\EventBannerImage;
use PHPUnit\Framework\TestCase;

/** The banner of a special event must be a real, wide JPEG/PNG/WebP image of sensible size. */
final class EventBannerImageTest extends TestCase
{
    /** A complete, decodable PNG (works with or without GD installed). */
    private static function png(int $width, int $height): string
    {
        $chunk = static fn (string $type, string $data): string =>
            pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
        $rows = str_repeat("\0" . str_repeat("\x7c\x3a\xed", $width), $height);
        return "\x89PNG\r\n\x1a\n"
            . $chunk('IHDR', pack('NN', $width, $height) . "\x08\x02\x00\x00\x00")
            . $chunk('IDAT', (string)gzcompress($rows))
            . $chunk('IEND', '');
    }

    private static function dataUrl(string $bytes, string $mime = 'image/png'): string
    {
        return 'data:' . $mime . ';base64,' . base64_encode($bytes);
    }

    public function testAcceptsAWideImage(): void
    {
        $image = EventBannerImage::parse(self::dataUrl(self::png(1600, 600)));

        self::assertSame('image/png', $image['mime']);
        self::assertSame([1600, 600], [$image['width'], $image['height']]);
        self::assertStringStartsWith("\x89PNG", $image['data']);
    }

    public function testAcceptsTheSmallestAllowedSize(): void
    {
        $image = EventBannerImage::parse(self::dataUrl(self::png(800, 300)));

        self::assertSame([800, 300], [$image['width'], $image['height']]);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function rejectedInputs(): array
    {
        return [
            'too small' => [self::dataUrl(self::png(640, 240)), 'ít nhất 800 x 300'],
            'portrait poster' => [self::dataUrl(self::png(900, 1200)), 'ảnh ngang'],
            'square' => [self::dataUrl(self::png(1000, 1000)), 'ảnh ngang'],
            'png bytes sent as jpeg' => [self::dataUrl(self::png(1600, 600), 'image/jpeg'), 'không phải ảnh hợp lệ'],
            'text pretending to be png' => [self::dataUrl('hello, not an image'), 'không phải ảnh hợp lệ'],
            'truncated header' => [self::dataUrl(substr(self::png(1600, 600), 0, 20)), 'không phải ảnh hợp lệ'],
            'gif is not offered' => ['data:image/gif;base64,R0lGODlhAQABAAAAACw=', 'JPG, PNG hoặc WebP'],
            'svg is not offered' => ['data:image/svg+xml;base64,PHN2Zy8+', 'JPG, PNG hoặc WebP'],
            'plain url' => ['https://example.com/banner.jpg', 'JPG, PNG hoặc WebP'],
            'broken base64' => ['data:image/png;base64,@@@@', 'JPG, PNG hoặc WebP'],
            'over 2 MB' => [self::dataUrl(str_repeat('a', EventBannerImage::MAX_BYTES + 1)), '2 MB'],
        ];
    }

    /** @dataProvider rejectedInputs */
    public function testRejects(string $input, string $messagePart): void
    {
        try {
            EventBannerImage::parse($input);
            self::fail('Expected the banner to be rejected.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString($messagePart, $e->getMessage());
        }
    }
}
