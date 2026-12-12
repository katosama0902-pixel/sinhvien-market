<?php

namespace App\Services;

/**
 * Checks the banner image of a special event, sent by the browser as a data URL.
 *
 * The banner is shown wide (announcements page, home page slider), so it must be a real
 * landscape image: JPEG, PNG or WebP, at most 2 MB, at least 800 x 300 px, and at least
 * 1.3 times wider than tall. The declared type must match the bytes.
 */
final class EventBannerImage
{
    public const MAX_BYTES = 2 * 1024 * 1024;
    public const MIN_WIDTH = 800;
    public const MIN_HEIGHT = 300;
    public const MIN_RATIO = 1.3;
    private const MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    /**
     * @return array{data:string, mime:string, width:int, height:int}
     * @throws \InvalidArgumentException with a message for the user
     */
    public static function parse(string $dataUrl): array
    {
        if (!preg_match('#\Adata:(image/(?:jpeg|png|webp));base64,([A-Za-z0-9+/]+={0,2})\z#', $dataUrl, $m)) {
            throw new \InvalidArgumentException('Ảnh banner phải là ảnh JPG, PNG hoặc WebP.');
        }
        // Reject oversized input before decoding it.
        if (strlen($m[2]) > intdiv(self::MAX_BYTES * 4, 3) + 4) {
            throw new \InvalidArgumentException('Ảnh banner tối đa 2 MB.');
        }
        $bytes = base64_decode($m[2], true);
        if ($bytes === false || $bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            throw new \InvalidArgumentException('Ảnh banner không đọc được hoặc lớn hơn 2 MB.');
        }

        $mime = $m[1];
        $detected = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $info = @getimagesizefromstring($bytes);
        if (!in_array($detected, self::MIMES, true) || $detected !== $mime
            || $info === false || ($info['mime'] ?? '') !== $mime) {
            throw new \InvalidArgumentException('Tệp đã chọn không phải ảnh hợp lệ hoặc bị hỏng.');
        }
        // Where GD is installed, the whole image must decode, not just its header.
        if (function_exists('imagecreatefromstring') && @imagecreatefromstring($bytes) === false) {
            throw new \InvalidArgumentException('Tệp đã chọn không phải ảnh hợp lệ hoặc bị hỏng.');
        }

        [$width, $height] = [(int)$info[0], (int)$info[1]];
        if ($width < self::MIN_WIDTH || $height < self::MIN_HEIGHT) {
            throw new \InvalidArgumentException(
                sprintf('Ảnh banner cần ít nhất %d x %d px (nên dùng 1600 x 600 px).', self::MIN_WIDTH, self::MIN_HEIGHT)
            );
        }
        if ($width < $height * self::MIN_RATIO) {
            throw new \InvalidArgumentException('Ảnh banner phải là ảnh ngang (nên dùng tỉ lệ 8:3, ví dụ 1600 x 600 px).');
        }

        return ['data' => $bytes, 'mime' => $mime, 'width' => $width, 'height' => $height];
    }
}
