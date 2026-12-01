<?php
declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Test;

use Kanboard\Plugin\Plumb\Support\Retention;
use PHPUnit\Framework\TestCase;

final class RetentionTest extends TestCase
{
    public function testUsesDefaultBelowMinimum(): void
    {
        self::assertSame(365, Retention::clamp(0, 30, 3650, 365));
    }

    public function testCapsDaysAboveMaximum(): void
    {
        self::assertSame(3650, Retention::clamp(99999, 30, 3650, 365));
    }

    public function testPreservesDaysWithinRangeIncludingBoundaries(): void
    {
        self::assertSame(30, Retention::clamp(30, 30, 3650, 365));
        self::assertSame(90, Retention::clamp(90, 30, 3650, 365));
        self::assertSame(3650, Retention::clamp(3650, 30, 3650, 365));
    }
}
