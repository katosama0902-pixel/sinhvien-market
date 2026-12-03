<?php

namespace App\Services\Matching;

/**
 * Image screening from embedding vectors only (no extra language-model call):
 *
 *  1. Duplicate photo: the new image is (almost) identical to an image already used by
 *     ANOTHER seller — typical of scams that reuse someone else's photo.
 *  2. Restricted look-alike: image and text share one vector space (Gemini Embedding 2),
 *     so the image is compared with short descriptions of restricted goods and with
 *     descriptions of ordinary student goods. It is flagged only when it is clearly
 *     closer to a restricted description than to every ordinary one (margin) AND close
 *     in absolute terms. Thresholds were calibrated on the demo catalogue
 *     (scripts/eval/calibrate-image-screening.php).
 *
 * Screening never rejects by itself: a hit only sends the listing to the admin queue
 * ("suspicious"). Pure — vectors in, verdict out.
 */
final class ImageScreening
{
    /** Same photo (resized, cropped, re-compressed) scored 0.92; two different photos at most 0.85. */
    public const DUPLICATE_MIN = 0.90;
    /** Restricted samples beat ordinary goods by >= +0.089, legit catalogue photos by <= +0.023. */
    public const CONCEPT_MARGIN = 0.05;
    /** ...and be at least this similar in absolute terms. */
    public const CONCEPT_MIN = 0.30;

    /** concept code => [label shown to admin, prototype text] */
    public const RESTRICTED = [
        'vape' => ['thuốc lá điện tử / vape', 'thuốc lá điện tử, vape, pod, tinh dầu vape'],
        'tobacco' => ['thuốc lá', 'bao thuốc lá, điếu thuốc lá'],
        'weapon' => ['vũ khí', 'súng, dao găm, vũ khí'],
        'drug' => ['thuốc / chất cấm', 'vỉ thuốc viên, thuốc kê đơn, chất cấm'],
        'ticket' => ['vé sự kiện / voucher', 'vé xem concert, vé sự kiện, vé xem phim, voucher giấy'],
    ];

    /** Ordinary goods sold by students, used as the reference for the margin. */
    public const ORDINARY = [
        'sách, giáo trình, vở',
        'laptop, điện thoại, tai nghe, bàn phím, chuột, màn hình',
        'nồi cơm điện, quạt, đèn bàn, ấm đun nước, đồ gia dụng',
        'quần áo, giày dép, túi xách, balo',
        'thước kẻ, bút, máy tính bỏ túi, dụng cụ học tập',
        'đàn guitar, ukulele, nhạc cụ',
        'vợt cầu lông, bóng đá, dụng cụ thể thao',
        'kệ nhựa, tủ vải, thùng nhựa, đồ dùng phòng ký túc xá',
        'linh kiện điện tử, mạch Arduino, mỏ hàn',
    ];

    /**
     * @param array<float> $image new image vector
     * @param array<int, array{vector:array<float>, sellerId:int}> $others existing image vectors by product id
     * @param array<string, array<float>> $restricted concept code => prototype vector
     * @param list<array<float>> $ordinary prototype vectors
     * @return array{flags:list<array{code:string, text:string}>, duplicateOf:?int, concept:?string, scores:array<string,float>}
     */
    public static function screen(array $image, int $sellerId, array $others, array $restricted, array $ordinary): array
    {
        $flags = [];
        $duplicateOf = null;
        $best = 0.0;
        foreach ($others as $productId => $other) {
            if ((int)$other['sellerId'] === $sellerId) {
                continue; // re-posting your own photo is fine
            }
            $sim = GeminiEmbeddingService::cosine($image, $other['vector']);
            if ($sim >= self::DUPLICATE_MIN && $sim > $best) {
                $best = $sim;
                $duplicateOf = (int)$productId;
            }
        }
        if ($duplicateOf !== null) {
            $flags[] = ['code' => 'duplicate', 'text' => sprintf(
                'Ảnh trùng %.0f%% với ảnh tin #%d của người bán khác (có thể lấy ảnh của người khác).',
                $best * 100, $duplicateOf)];
        }

        $ordinaryBest = 0.0;
        foreach ($ordinary as $vector) {
            $ordinaryBest = max($ordinaryBest, GeminiEmbeddingService::cosine($image, $vector));
        }
        $scores = ['ordinary' => round($ordinaryBest, 4)];
        $concept = null;
        $conceptScore = 0.0;
        foreach ($restricted as $code => $vector) {
            $sim = GeminiEmbeddingService::cosine($image, $vector);
            $scores[$code] = round($sim, 4);
            if ($sim >= self::CONCEPT_MIN && $sim - $ordinaryBest >= self::CONCEPT_MARGIN && $sim > $conceptScore) {
                $concept = (string)$code;
                $conceptScore = $sim;
            }
        }
        if ($concept !== null) {
            $label = self::RESTRICTED[$concept][0] ?? $concept;
            $flags[] = ['code' => $concept, 'text' => $concept === 'ticket'
                ? 'Ảnh giống vé sự kiện / voucher: không thể xác minh vé thật qua ảnh, cần Admin kiểm tra.'
                : "Ảnh giống hàng hạn chế ({$label}), cần Admin kiểm tra."];
        }
        return ['flags' => $flags, 'duplicateOf' => $duplicateOf, 'concept' => $concept, 'scores' => $scores];
    }
}
