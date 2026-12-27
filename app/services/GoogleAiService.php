<?php

namespace App\Services;

class GoogleAiService
{
    private const API_BASE = 'https://generativelanguage.googleapis.com/v1beta/models/';
    /**
     * Tried in order; the next one is used when a model is overloaded (503),
     * rate-limited (429) or not available to this key (e.g. gemini-2.5-flash is
     * closed to keys created after its retirement). Override with
     * GEMINI_CHAT_MODEL=model-a,model-b in .env.
     */
    private const DEFAULT_MODELS = ['gemini-3.1-flash-lite', 'gemini-3.5-flash-lite', 'gemini-flash-lite-latest'];
    /** Share of the remaining budget one model may use while other models are still waiting (27/12: one hung model took all 25 s). */
    private const FIRST_TRY_SHARE = 0.6;

    /**
     * Why the last firstAnswer() call got no answer: 'quota' (429 / quota exceeded on every
     * model tried), 'timeout', 'busy' (503 / other API error) or null when it succeeded.
     * Lets callers tell the user whether to retry in a minute.
     */
    public static ?string $lastFailure = null;
    public const NO_KEY_MESSAGE = 'Xin lỗi, hiện tại Trợ lý AI đang không thể kết nối với máy chủ.';
    public const BUSY_MESSAGE = 'Xin lỗi, hiện tại Trợ lý AI đang bận một chút, cậu vui lòng đợi chủ shop phản hồi nha!';

    /**
     * Send a prompt to Google Gemini and return the answer, or a friendly
     * Vietnamese fallback message when the AI is unavailable.
     */
    public static function askGemini(string $prompt): string
    {
        if (self::apiKey() === '') {
            return self::NO_KEY_MESSAGE;
        }
        return self::tryAsk($prompt) ?? self::BUSY_MESSAGE;
    }

    /**
     * Same request, but returns null on any failure so callers can decide not
     * to show anything (e.g. never post a fake "AI is down" chat message).
     * $timeoutSeconds is the total budget for all fallback models. Background
     * callers can afford more than the 10 s used for requests a user waits on.
     */
    public static function tryAsk(string $prompt, int $timeoutSeconds = 10): ?string
    {
        $apiKey = self::apiKey();
        if ($apiKey === '') {
            return null;
        }

        return self::firstAnswer([['text' => $prompt]], $apiKey, $timeoutSeconds, 0.7);
    }

    /**
     * Prompt plus one image in the SAME request (Gemini is multimodal), for checks
     * that must look at the picture, e.g. listing moderation. Low temperature: the
     * answer is a classification, not conversation. Null on any failure.
     */
    public static function tryAskWithImage(string $prompt, ?string $imageBytes, ?string $mime, int $timeoutSeconds = 20, float $temperature = 0.1): ?string
    {
        $apiKey = self::apiKey();
        if ($apiKey === '') {
            return null;
        }
        $parts = [['text' => $prompt]];
        if ($imageBytes !== null && $imageBytes !== '' && $mime !== null) {
            $parts[] = ['inline_data' => ['mime_type' => $mime, 'data' => base64_encode($imageBytes)]];
        }
        return self::firstAnswer($parts, $apiKey, $timeoutSeconds, $temperature);
    }

    /**
     * Prompt answered with Google Search grounding: Gemini looks the facts up on the
     * web and reports the pages it used. Returns the text and the source pages
     * (title + link), or null on any failure.
     *
     * @return array{text:string, sources:list<array{title:string, url:string}>}|null
     */
    public static function tryAskGrounded(string $prompt, int $timeoutSeconds = 20): ?array
    {
        $apiKey = self::apiKey();
        if ($apiKey === '') {
            return null;
        }
        $deadline = microtime(true) + max(1, $timeoutSeconds);
        foreach (self::models() as $model) {
            $left = (int)floor($deadline - microtime(true));
            if ($left < 3) {
                break;
            }
            $data = self::call($model, [
                'contents' => [['parts' => [['text' => $prompt]]]],
                'tools' => [['google_search' => new \stdClass()]],
                'generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => 1024],
            ], $apiKey, $left);
            $parts = $data['candidates'][0]['content']['parts'] ?? null;
            if (!is_array($parts)) {
                continue;
            }
            $text = trim(implode('', array_map(fn ($p) => (string)($p['text'] ?? ''), $parts)));
            if ($text === '') {
                continue;
            }
            $sources = [];
            foreach ($data['candidates'][0]['groundingMetadata']['groundingChunks'] ?? [] as $chunk) {
                $url = (string)($chunk['web']['uri'] ?? '');
                if ($url !== '' && preg_match('#^https://#i', $url)) {
                    $sources[$url] = ['title' => mb_substr((string)($chunk['web']['title'] ?? parse_url($url, PHP_URL_HOST)), 0, 120), 'url' => $url];
                }
            }
            return ['text' => $text, 'sources' => array_values(array_slice($sources, 0, 6))];
        }
        return null;
    }

    /** Raw generateContent call; decoded JSON or null. */
    private static function call(string $model, array $payload, string $apiKey, int $timeoutSeconds): ?array
    {
        $ch = curl_init(self::API_BASE . rawurlencode($model) . ':generateContent');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', 'x-goog-api-key: ' . $apiKey]);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeoutSeconds);
        $env = $_ENV['APP_ENV'] ?? (getenv('APP_ENV') ?: 'production');
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, !in_array($env, ['local', 'development'], true));
        $response = curl_exec($ch);
        if (curl_error($ch)) {
            error_log("Google AI Connection Error ($model): " . curl_error($ch));
            return null;
        }
        $data = json_decode((string)$response, true);
        if (isset($data['error']['message'])) {
            error_log("Google AI API Error ($model): " . $data['error']['message']);
            return null;
        }
        return is_array($data) ? $data : null;
    }

    /**
     * Tries the models in order within ONE time budget. The budget covers the
     * whole fallback chain, so an overloaded Gemini can never push a request a
     * user is waiting on past PHP's max_execution_time (it used to be per model:
     * 2 x 20 s on a 30 s limit = HTTP 500 when posting a listing).
     *
     * @param list<array<string, mixed>> $parts
     */
    private static function firstAnswer(array $parts, string $apiKey, int $budgetSeconds, float $temperature): ?string
    {
        $deadline = microtime(true) + max(1, $budgetSeconds);
        $models = self::models();
        $reasons = [];
        foreach ($models as $i => $model) {
            $left = (int)floor($deadline - microtime(true));
            if ($left < 3) {
                break; // not enough time left for a useful answer
            }
            $reason = null;
            $answer = self::request($model, $parts, $apiKey, self::attemptSeconds($left, $i < count($models) - 1), $temperature, $reason);
            if ($answer !== null) {
                self::$lastFailure = null;
                return $answer;
            }
            $reasons[] = $reason;
        }
        self::$lastFailure = self::summarizeFailure($reasons);
        return null;
    }

    /** Seconds one model may use: a slow model must leave the next one a real chance. */
    public static function attemptSeconds(int $left, bool $moreModelsWaiting): int
    {
        if (!$moreModelsWaiting) {
            return $left;
        }
        return max(3, min($left, (int)floor($left * self::FIRST_TRY_SHARE)));
    }

    /** @param list<?string> $reasons one entry per model tried */
    public static function summarizeFailure(array $reasons): string
    {
        if ($reasons !== [] && count(array_filter($reasons, fn ($r) => $r === 'quota')) === count($reasons)) {
            return 'quota';
        }
        if (in_array('timeout', $reasons, true)) {
            return 'timeout';
        }
        return 'busy';
    }

    /** @param list<array<string, mixed>> $parts */
    private static function request(string $model, array $parts, string $apiKey, int $timeoutSeconds, float $temperature, ?string &$reason = null): ?string
    {
        $reason = 'busy';
        $generation = [
            // Chat: 0.7 để AI nói chuyện giống người thật; phân loại/kiểm duyệt: thấp.
            'temperature' => $temperature,
            'maxOutputTokens' => 800,
        ];
        if (str_starts_with($model, 'gemini-2.5')) {
            // gemini-2.5-flash là model "thinking" — tắt thinking để AI trả lời
            // thẳng, không tốn hết token vào phần suy nghĩ (gây cụt câu).
            // Newer models reject thinkingBudget=0, so it is only sent here.
            $generation['thinkingConfig'] = ['thinkingBudget' => 0];
        }
        $payload = [
            'contents' => [
                ['parts' => $parts],
            ],
            'generationConfig' => $generation,
        ];

        $ch = curl_init(self::API_BASE . rawurlencode($model) . ':generateContent');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        // Key goes in a header, not the URL, so it never lands in proxy/access logs.
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', 'x-goog-api-key: ' . $apiKey]);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeoutSeconds);
        // SSL verify: tắt chỉ ở môi trường local (Laragon), BẮT BUỘC bật khi production
        $env = $_ENV['APP_ENV'] ?? (getenv('APP_ENV') ?: 'production');
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, !in_array($env, ['local', 'development'], true));

        $response = curl_exec($ch);
        $error = curl_error($ch);

        if ($error) {
            error_log("Google AI Connection Error ($model): " . $error);
            if (stripos($error, 'timed out') !== false) {
                $reason = 'timeout';
            }
            return null;
        }

        $data = json_decode((string)$response, true);
        if (isset($data['candidates'][0]['content']['parts'][0]['text'])) {
            return trim($data['candidates'][0]['content']['parts'][0]['text']);
        }
        if (isset($data['error']['message'])) {
            // Log lỗi API (như hết tiền/hết lượt) để dev kiểm tra
            error_log("Google AI API Error ($model): " . $data['error']['message']);
            $status = (string)($data['error']['status'] ?? '');
            if ((int)($data['error']['code'] ?? 0) === 429 || $status === 'RESOURCE_EXHAUSTED' || stripos($data['error']['message'], 'quota') !== false) {
                $reason = 'quota';
            }
        }
        return null;
    }

    /** @return list<string> */
    private static function models(): array
    {
        $configured = $_ENV['GEMINI_CHAT_MODEL'] ?? (getenv('GEMINI_CHAT_MODEL') ?: '');
        $models = array_values(array_filter(array_map('trim', explode(',', (string)$configured))));
        return $models ?: self::DEFAULT_MODELS;
    }

    /** .env values land in $_ENV; injected process env (Railway, CLI server) only in getenv(). */
    private static function apiKey(): string
    {
        $key = $_ENV['GEMINI_API_KEY'] ?? null;
        if ($key === null) {
            $key = getenv('GEMINI_API_KEY') ?: '';
        }
        return trim((string)$key);
    }
}
