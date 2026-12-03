<?php

namespace Tests\Unit;

use App\Controllers\AdminApiController;
use PHPUnit\Framework\TestCase;

/** Helpers added for the QA report of 2026-12-03 (BUG-08, BUG-20, BUG-22). */
final class QaRegressionHelpersTest extends TestCase
{
    public function test_banner_links_allow_only_http_and_internal_paths(): void
    {
        foreach (['', '/products', '/nearby?radiusKm=2', 'https://hutech.edu.vn', 'http://example.com/a?b=c'] as $ok) {
            self::assertTrue(AdminApiController::safeLink($ok), $ok);
        }
        foreach (['javascript:alert(1)', 'JaVaScRiPt:alert(1)', 'data:text/html,x', '//evil.example.com', 'vbscript:x', '/\\evil.com', 'ftp://x.y', 'https://'] as $bad) {
            self::assertFalse(AdminApiController::safeLink($bad), $bad);
        }
    }

    public function test_csv_cells_that_look_like_formulas_are_neutralised(): void
    {
        self::assertSame("'=1+1", AdminApiController::csvText('=1+1'));
        self::assertSame("'+84123", AdminApiController::csvText('+84123'));
        self::assertSame("'-2", AdminApiController::csvText('-2'));
        self::assertSame("'@SUM(A1)", AdminApiController::csvText('@SUM(A1)'));
        self::assertSame('Nguyễn Văn A', AdminApiController::csvText('Nguyễn Văn A'));
        self::assertSame('', AdminApiController::csvText(null));
    }

    public function test_giveaway_end_time_is_read_as_vietnam_time(): void
    {
        self::assertSame('2026-12-10 20:00:00', AdminApiController::localDateTime('2026-12-10T20:00')?->format('Y-m-d H:i:s'));
        self::assertSame('2026-12-10 20:00:00', AdminApiController::localDateTime('2026-12-10 20:00:00')?->format('Y-m-d H:i:s'));
        // A UTC value from an old client is converted, not stored 7 hours off.
        self::assertSame('2026-12-10 20:00:00', AdminApiController::localDateTime('2026-12-10T13:00:00.000Z')?->format('Y-m-d H:i:s'));
        self::assertSame('2026-12-10 20:00:00', AdminApiController::localDateTime('2026-12-10T20:00:00+07:00')?->format('Y-m-d H:i:s'));
        self::assertNull(AdminApiController::localDateTime('không phải ngày'));
        self::assertNull(AdminApiController::localDateTime(''));
    }
}
