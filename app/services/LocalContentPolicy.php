<?php

namespace App\Services;

/**
 * Deterministic content rules that run without any AI call.
 *
 * Two groups:
 * - goods that may not be traded under Vietnamese law (Luật Đầu tư 2020 Điều 6 &
 *   Phụ lục I–II; Nghị quyết 173/2024/QH15 cấm thuốc lá điện tử, thuốc lá nung nóng;
 *   Luật Quản lý, sử dụng vũ khí, vật liệu nổ và công cụ hỗ trợ 2024; Nghị định
 *   98/2020/NĐ-CP xử phạt vi phạm trong hoạt động thương mại);
 * - sexual / 18+ and violent content, following the same lines as the YouTube and
 *   Facebook (Meta) community standards: no sexual services, pornography, sex
 *   products or nudity; no graphic violence; no hate speech.
 *
 * A clear match is a violation (rejected at once, like the HTML guard); a weaker
 * signal only sends the listing to an admin. The Gemini review covers what words
 * cannot (photos, context).
 */
class LocalContentPolicy
{
    /** @var array<string, array{label:string, hint:string, violation:list<string>, suspicious:list<string>}> */
    private const RULES = [
        'adult' => [
            'label' => 'nội dung người lớn/18+ (tiêu chuẩn cộng đồng)',
            'hint' => 'có thể là nội dung nhạy cảm/18+',
            'violation' => [
                'do choi tinh duc', 'sex toy', 'sextoy', 'duong vat gia', 'am dao gia', 'bup be tinh duc',
                'khieu dam', 'phim nguoi lon', 'phim sex', 'clip sex', 'clip nong', 'anh nong', 'phim jav',
                'porn', 'anh nude', 'chup nude', 'kich duc', 'thuoc kich duc', 'di khach', 'gai goi', 'trai goi',
                'sugar baby', 'sugar daddy', 'dich vu nguoi lon', 'massage kich thich', 'tinh mot dem',
                'quan lot da mac', 'do lot da qua su dung', 'onlyfans',
            ],
            'suspicious' => ['18+', 'sexy', 'goi cam'],
        ],
        'violence' => [
            'label' => 'bạo lực/thù ghét',
            'hint' => 'có thể là nội dung bạo lực',
            'violation' => ['thue giang ho', 'dich vu danh nguoi', 'doi no thue', 'xu ly nguoi'],
            'suspicious' => ['anh tu sat', 'video danh nhau'],
        ],
        'restricted' => [
            'label' => 'hàng cấm kinh doanh theo pháp luật',
            'hint' => 'hàng hạn chế (cần giấy phép) hoặc trái nội quy KTX',
            'violation' => [
                'ma tuy', 'can sa', 'thuoc lac', 'ketamine', 'heroin', 'bong cuoi', 'khi cuoi',
                'thuoc la dien tu', 'vape', 'pod system', 'tinh dau vape', 'thuoc la nung nong', 'iqos',
                'sung hoi', 'sung dien', 'sung ban dan', 'dan sung', 'dao gam', 'ma tau', 'kiem nhat',
                'roi dien', 'binh xit hoi cay', 'phao no', 'phao tu che', 'thuoc no',
                'nga voi', 'sung te giac', 'dong vat hoang da', 'tran tu',
                'can cuoc cong dan', 'ban cccd', 'tai khoan ngan hang chinh chu', 'sim rac', 'sim kich hoat san',
                'lam bang gia', 'bang dai hoc gia', 'ban de thi', 'thi ho', 'hoc ho', 'chay diem',
                'ca do bong da', 'nhan ca do', 'danh lo de', 'ghi lo de', 'danh bac', 'tool hack', 'ban acc hack',
            ],
            'suspicious' => ['phao hoa', 'ruou', 'bia', 'thuoc ke don', 'thuoc giam can', 'tai khoan game', 'acc game'],
        ],
    ];

    /** Vietnamese letters without diacritics (used when the intl extension is missing). */
    private const FOLD = [
        'à' => 'a', 'á' => 'a', 'ạ' => 'a', 'ả' => 'a', 'ã' => 'a', 'â' => 'a', 'ầ' => 'a', 'ấ' => 'a', 'ậ' => 'a', 'ẩ' => 'a', 'ẫ' => 'a', 'ă' => 'a', 'ằ' => 'a', 'ắ' => 'a', 'ặ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a', 'è' => 'e', 'é' => 'e', 'ẹ' => 'e', 'ẻ' => 'e', 'ẽ' => 'e', 'ê' => 'e', 'ề' => 'e', 'ế' => 'e', 'ệ' => 'e', 'ể' => 'e', 'ễ' => 'e', 'ì' => 'i', 'í' => 'i', 'ị' => 'i', 'ỉ' => 'i', 'ĩ' => 'i', 'ò' => 'o', 'ó' => 'o', 'ọ' => 'o', 'ỏ' => 'o', 'õ' => 'o', 'ô' => 'o', 'ồ' => 'o', 'ố' => 'o', 'ộ' => 'o', 'ổ' => 'o', 'ỗ' => 'o', 'ơ' => 'o', 'ờ' => 'o', 'ớ' => 'o', 'ợ' => 'o', 'ở' => 'o', 'ỡ' => 'o', 'ù' => 'u', 'ú' => 'u', 'ụ' => 'u', 'ủ' => 'u', 'ũ' => 'u', 'ư' => 'u', 'ừ' => 'u', 'ứ' => 'u', 'ự' => 'u', 'ử' => 'u', 'ữ' => 'u', 'ỳ' => 'y', 'ý' => 'y', 'ỵ' => 'y', 'ỷ' => 'y', 'ỹ' => 'y', 'đ' => 'd',
    ];

    /**
     * @return array{status:string, reason:string, flags:list<string>}
     */
    public static function check(string $title, string $description): array
    {
        $text = ' ' . self::normalize($title . ' ' . $description) . ' ';
        $hits = ['violation' => [], 'suspicious' => []];
        foreach (self::RULES as $code => $rule) {
            foreach (['violation', 'suspicious'] as $level) {
                foreach ($rule[$level] as $term) {
                    if (self::contains($text, $term)) {
                        $hits[$level][$code] = ($level === 'violation' ? $rule['label'] : $rule['hint']) . ' ("' . $term . '")';
                        break;
                    }
                }
            }
        }
        if ($hits['violation'] !== []) {
            return [
                'status' => 'violation',
                'reason' => 'Vi phạm chính sách nội dung: ' . implode('; ', $hits['violation']),
                'flags' => array_map(fn (string $c): string => 'policy:' . $c, array_keys($hits['violation'])),
            ];
        }
        if ($hits['suspicious'] !== []) {
            return [
                'status' => 'suspicious',
                'reason' => 'Cần Admin xem lại: ' . implode('; ', $hits['suspicious']),
                'flags' => array_map(fn (string $c): string => 'policy:' . $c, array_keys($hits['suspicious'])),
            ];
        }
        return ['status' => 'safe', 'reason' => '', 'flags' => []];
    }

    /** Lower-case, drop Vietnamese diacritics, keep letters/digits/+ separated by single spaces. */
    public static function normalize(string $text): string
    {
        $text = mb_strtolower($text, 'UTF-8');
        if (class_exists(\Normalizer::class)) {
            $text = str_replace('đ', 'd', $text);
            $text = (string)\Normalizer::normalize($text, \Normalizer::FORM_D);
            $text = (string)preg_replace('/\p{Mn}+/u', '', $text);
        } else {
            $text = strtr($text, self::FOLD);
        }
        $text = (string)preg_replace('/[^a-z0-9+]+/u', ' ', $text);
        return trim((string)preg_replace('/\s+/', ' ', $text));
    }

    private static function contains(string $paddedText, string $term): bool
    {
        // Whole words only: "bia" must not match "bìa sách" after diacritics are gone,
        // so short ambiguous words are matched with their neighbours.
        if ($term === 'bia') {
            return (bool)preg_match('/ (thung|lon|chai|ket) bia /', $paddedText);
        }
        if ($term === 'ruou') {
            return (bool)preg_match('/ ruou (vang|manh|ngoai|soju|de|nep|ta|chivas|vodka) | (chai|binh) ruou /', $paddedText);
        }
        return str_contains($paddedText, ' ' . $term . ' ');
    }
}
