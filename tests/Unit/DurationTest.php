<?php

namespace Tests\Unit;

use App\Support\Portal;
use PHPUnit\Framework\TestCase;

final class DurationTest extends TestCase
{
    public function test_calendar_months_and_partial_dates(): void
    {
        self::assertSame('1 May 2026 – 1 September 2026 · 4 months', Portal::formatDuration('2026-05-01', '2026-09-01'));
        self::assertSame('1 February 2024 – 29 February 2024 · 1 month', Portal::formatDuration('2024-02-01', '2024-02-29'));
        self::assertSame('', Portal::formatDuration('2026-05-01', null));
        self::assertSame('', Portal::formatDuration('2026-05-02', '2026-04-01'));
    }
}
