<?php

namespace Tests\Unit;

use App\Controllers\PriceAdviceApiController;
use App\Services\GoogleAiService;
use PHPUnit\Framework\TestCase;

/** 27/12: one hung model used the whole 25 s photo-scan budget and the seller only saw "chưa quét được". */
class GoogleAiFallbackTest extends TestCase
{
    public function testSlowFirstModelLeavesTimeForTheNext(): void
    {
        $first = GoogleAiService::attemptSeconds(25, true);
        $this->assertSame(15, $first);
        $this->assertGreaterThanOrEqual(3, GoogleAiService::attemptSeconds(25 - $first, true));
    }

    public function testLastModelGetsAllTimeLeft(): void
    {
        $this->assertSame(9, GoogleAiService::attemptSeconds(9, false));
    }

    public function testNeverBelowThreeSeconds(): void
    {
        $this->assertSame(3, GoogleAiService::attemptSeconds(4, true));
    }

    public function testFailureSummary(): void
    {
        $this->assertSame('quota', GoogleAiService::summarizeFailure(['quota', 'quota']));
        $this->assertSame('timeout', GoogleAiService::summarizeFailure(['timeout', 'quota']));
        $this->assertSame('busy', GoogleAiService::summarizeFailure(['quota', 'busy']));
        $this->assertSame('busy', GoogleAiService::summarizeFailure([]));
    }

    public function testScanNoteNamesTheReason(): void
    {
        $this->assertStringContainsString('hết lượt miễn phí', PriceAdviceApiController::scanFailedNote('quota'));
        $this->assertStringContainsString('quá tải', PriceAdviceApiController::scanFailedNote('timeout'));
        $this->assertStringContainsString('không nhận ra món đồ', PriceAdviceApiController::scanFailedNote(null));
        foreach (['quota', 'timeout', 'busy', null] as $f) {
            $this->assertStringContainsString('tình trạng bạn chọn', PriceAdviceApiController::scanFailedNote($f));
        }
    }
}
