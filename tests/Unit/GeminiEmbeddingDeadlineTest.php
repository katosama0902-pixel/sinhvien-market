<?php
namespace Tests\Unit;

use App\Services\Matching\GeminiEmbeddingService;
use App\Services\Matching\SmartSearchService;
use Tests\TestCase;

/**
 * Round 19 (13/12): Gemini was overloaded and a search that had to embed ~50 new demo
 * listings ran into PHP's 30 s limit (HTTP 500). One deadline now bounds every call.
 */
class GeminiEmbeddingDeadlineTest extends TestCase
{
    private array|string|false $savedEnv = false;
    private ?string $savedSuper = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedEnv = getenv('GEMINI_EMBEDDING_API_KEYS');
        $this->savedSuper = $_ENV['GEMINI_EMBEDDING_API_KEYS'] ?? null;
        // A fake key: these tests must never reach the network.
        $_ENV['GEMINI_EMBEDDING_API_KEYS'] = 'unit-test-key-not-real';
    }

    protected function tearDown(): void
    {
        if ($this->savedSuper === null) {
            unset($_ENV['GEMINI_EMBEDDING_API_KEYS']);
        } else {
            $_ENV['GEMINI_EMBEDDING_API_KEYS'] = $this->savedSuper;
        }
        if ($this->savedEnv !== false) {
            putenv('GEMINI_EMBEDDING_API_KEYS=' . $this->savedEnv);
        }
        parent::tearDown();
    }

    public function test_a_call_after_the_deadline_returns_at_once_without_calling_gemini()
    {
        $gemini = new GeminiEmbeddingService();
        $this->assertTrue($gemini->available());
        $gemini->setDeadline(microtime(true) - 1);

        $t = microtime(true);
        $this->assertNull($gemini->embedText('nồi cơm điện', 'RETRIEVAL_QUERY'));
        $this->assertNull($gemini->embedImage("\xFF\xD8\xFF", 'image/jpeg'));
        $this->assertLessThan(0.5, microtime(true) - $t);
        $this->assertSame('time_budget', $gemini->lastError());
    }

    public function test_less_than_two_seconds_left_is_not_worth_a_call()
    {
        $gemini = new GeminiEmbeddingService();
        $gemini->setDeadline(microtime(true) + 1.5);
        $this->assertNull($gemini->embedText('ấm siêu tốc', 'RETRIEVAL_QUERY'));
        $this->assertSame('time_budget', $gemini->lastError());
    }

    public function test_the_search_budget_leaves_room_under_php_max_execution_time()
    {
        // 30 s default limit: DB work and ranking need the rest.
        $this->assertLessThanOrEqual(20, SmartSearchService::GEMINI_BUDGET_SECONDS);
        $this->assertGreaterThanOrEqual(5, SmartSearchService::GEMINI_BUDGET_SECONDS);
    }
}
