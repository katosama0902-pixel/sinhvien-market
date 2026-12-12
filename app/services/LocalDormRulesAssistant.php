<?php

namespace App\Services;

use App\Models\ResidenceNotice;
use App\Services\Matching\VietnameseBm25;

/**
 * Retrieval-only assistant: answers strictly from published dorm rules.
 *
 * Rules are ranked with the same Vietnamese BM25 used by marketplace search
 * (diacritics-insensitive, stopwords removed, unigrams + bigrams), so
 * "gio gioi nghiem" finds "Giờ giới nghiêm" and filler words such as
 * "khi nào" / "được không" no longer match every rule. Uses its own stopword list.
 */
class LocalDormRulesAssistant
{
    /**
     * BM25+coverage score below which a rule is not considered an answer. Measured on the
     * 19 published rules: real questions score 0.75+, off-topic ones (bus fares, weather,
     * canteen) 0.44–0.51 because short words collide once accents are gone (vé/về/vệ).
     */
    private const MIN_SCORE = 0.55;
    /**
     * Topics the dorm rules do not cover (diacritics-free) and who answers them instead.
     * Checked first, so "học phí" is not answered with the dorm fee rule.
     */
    private const OUT_OF_SCOPE = [
        'hoc phi' => 'phòng Kế hoạch – Tài chính của trường', 'hoc bong' => 'phòng Công tác sinh viên của trường',
        'mon hoc' => 'phòng Đào tạo của trường', 'hoc phan' => 'phòng Đào tạo của trường', 'lich thi' => 'phòng Đào tạo của trường',
        'diem thi' => 'phòng Đào tạo của trường', 'thoi khoa bieu' => 'phòng Đào tạo của trường', 'tot nghiep' => 'phòng Đào tạo của trường',
        'xe buyt' => 'đơn vị vận tải hoặc trang thông tin xe buýt', 'thoi tiet' => 'dịch vụ dự báo thời tiết',
    ];
    /** Secondary rules are shown only when nearly as relevant as the best one. */
    private const RELATIVE_CUTOFF = 0.85;
    private const MAX_SOURCES = 2;
    /**
     * Stopwords for rule lookup (diacritics-free). Separate from the marketplace
     * list, which drops words such as "tiền" (ưu tiên) and "thuốc" (kích thước)
     * that matter here. Words that collide with topic words once accents are gone
     * (máy, thẻ, tối, báo, bàn giao) are deliberately kept.
     */
    private const STOPWORDS = [
        'va', 'hoac', 'voi', 'cua', 'cho', 'trong', 'tren', 'duoi', 'cac', 'nhung', 'mot', 'nay', 'kia', 'rat',
        'co', 'khong', 'tai', 'de', 'la', 'khi', 'nao', 'nhieu', 'sao', 'duoc', 'gi', 'ai', 'oi', 'nhe', 'vay',
        'thi', 'em', 'hoi', 'xin', 'phai', 'bi', 'neu', 'nhu', 'minh', 'ban', 'muon', 'can', 'dau', 'ktx',
        'sinh', 'vien', 'chao', 'hoc', 'truong', 'den', 'tu', 'thi',
    ];

    /**
     * Everyday phrasings (diacritics-free) -> words the rules actually use.
     * Students ask "mấy giờ đóng cửa" while the rule says "giờ mở cổng / giới nghiêm";
     * without this, "cửa" is a stopword-like filler and "mấy" collides with "máy".
     */
    private const SYNONYMS = [
        'dong cua' => 'cong gioi nghiem', 'khoa cong' => 'cong gioi nghiem', 've muon' => 'gioi nghiem cong',
        'gio ve' => 'gioi nghiem cong', 'di choi khuya' => 'gioi nghiem', 'ban be' => 'khach den tham',
        'nguoi yeu' => 'khach den tham', 'ngu lai' => 'khach qua dem', 'on ao' => 'yen tinh', 'karaoke' => 'yen tinh',
        'hu hong' => 'bao hong sua chua', 'bi hong' => 'bao hong sua chua', 'chay no' => 'phong chay chua chay',
        'xe may' => 'gui xe', 'nuoi meo' => 'thu cung', 'nuoi cho' => 'thu cung', 'uong ruou' => 'ruou bia',
        'chuyen phong' => 'chuyen phong tra phong', 'roi ktx' => 'tra phong', 'nau com' => 'nau an thiet bi dien',
        'hut thuoc' => 'thuoc la', 'vape' => 'thuoc la dien tu', 'pod' => 'thuoc la dien tu', 'shisha' => 'thuoc la',
        'uong bia' => 'ruou bia', 'nhau' => 'ruou bia', 'say xin' => 'ruou bia',
        'tam tru' => 'dang ky tam tru', 've que' => 'vang mat', 'vang nha' => 'vang mat', 'di thuc tap' => 'vang mat',
        'bi phat' => 'xu ly vi pham', 'ky luat' => 'xu ly vi pham khien trach canh cao', 'bi duoi' => 'xu ly vi pham cham dut hop dong',
        'khien trach' => 'xu ly vi pham', 'canh cao' => 'xu ly vi pham',
        'quyen loi' => 'quyen', 'khieu nai' => 'quyen kien nghi khieu nai', 'bi cam' => 'nghiem cam', 'cam lam' => 'nghiem cam',
        'co bac' => 'danh bac nghiem cam', 'danh bai' => 'danh bac nghiem cam', 'ma tuy' => 'ma tuy nghiem cam',
        'cho o ke' => 'chuyen nhuong cho thue lai', 'o ghep' => 'chuyen nhuong cho thue lai', 'sang phong' => 'chuyen nhuong cho thue lai',
        'co chay' => 'phong chay chua chay bao chay', 'bi chay' => 'phong chay chua chay bao chay', 'hoa hoan' => 'phong chay chua chay',
        'mat khau' => 'wifi dang nhap', 'mang yeu' => 'wifi', 'internet' => 'wifi',
    ];

    public function __construct(private readonly ResidenceNotice $notices = new ResidenceNotice())
    {
    }

    /**
     * @return array{answer:string,sources:list<array{id:int,title:string}>,modelKey:string}
     */
    public function answer(string $question, ?int $userId): array
    {
        $plain = ' ' . VietnameseBm25::stripDiacritics($question) . ' ';
        foreach (self::OUT_OF_SCOPE as $phrase => $who) {
            if (preg_match('/\b' . preg_quote($phrase, '/') . '\b/u', $plain)) {
                return [
                    'answer' => "Câu hỏi này nằm ngoài nội quy KTX. Bạn vui lòng liên hệ {$who} để được giải đáp chính xác.",
                    'sources' => [],
                    'modelKey' => 'local-dorm-rules-bm25-vi-v3',
                ];
            }
        }
        $rules = [];
        $documents = [];
        foreach ($this->notices->activeRulesForAssistant($userId) as $rule) {
            $id = (int)$rule['id'];
            $rules[$id] = $rule;
            // Title counted twice, as in marketplace search.
            $documents[$id] = $rule['title'] . ' ' . $rule['title'] . ' ' . strip_tags((string)$rule['body']);
        }

        $scores = VietnameseBm25::scores($this->expand($question), $documents, self::STOPWORDS);
        arsort($scores);
        $best = (float)(reset($scores) ?: 0.0);

        $sources = [];
        $answers = [];
        if ($best >= self::MIN_SCORE) {
            foreach ($scores as $id => $score) {
                if ($score < self::MIN_SCORE || $score < $best * self::RELATIVE_CUTOFF || count($sources) >= self::MAX_SOURCES) {
                    break;
                }
                $rule = $rules[$id];
                $sources[] = ['id' => (int)$rule['id'], 'title' => (string)$rule['title']];
                // Rules end with their legal basis ("Căn cứ: …"): keep it in the answer.
                $answers[] = '• ' . $rule['title'] . ': ' . mb_substr(trim(strip_tags((string)$rule['body'])), 0, 1000);
            }
        }

        return [
            'answer' => $answers
                ? implode("\n\n", $answers)
                : 'Tôi chưa tìm thấy quy định phù hợp trong các nội quy đang được công bố. Vui lòng liên hệ Ban quản lý KTX để được xác nhận.',
            'sources' => $sources,
            'modelKey' => 'local-dorm-rules-bm25-vi-v3',
        ];
    }

    private function expand(string $question): string
    {
        $plain = VietnameseBm25::stripDiacritics($question);
        // Question fillers: "bao" in "bao nhiêu" must not match "báo hỏng".
        $plain = (string)preg_replace('/\b(bao nhieu|bao lau|nhu the nao|the nao|ra sao)\b/u', ' ', $plain);
        $extra = [];
        foreach (self::SYNONYMS as $phrase => $terms) {
            if (preg_match('/\b' . preg_quote($phrase, '/') . '\b/u', $plain)) {
                $extra[] = $terms;
            }
        }
        return trim($plain . ' ' . implode(' ', $extra));
    }
}
