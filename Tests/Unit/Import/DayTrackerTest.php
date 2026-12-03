<?php

declare(strict_types=1);

/*
 * This file is part of the "typo3_page_metrics" TYPO3 CMS extension.
 *
 * (c) 2026 Konrad Michalik <hej@konradmichalik.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KonradMichalik\Typo3PageMetrics\Tests\Unit\Import;

use DateTimeImmutable;
use KonradMichalik\Typo3PageMetrics\Import\DayTracker;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * DayTrackerTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class DayTrackerTest extends TestCase
{
    public function testReportsADayOnlyWhenTheFactsMoveForwardToIt(): void
    {
        $subject = new DayTracker('stub', true);

        self::assertEquals(new DateTimeImmutable('2026-01-01'), $subject->observe(new DateTimeImmutable('2026-01-01')));
        self::assertNull($subject->observe(new DateTimeImmutable('2026-01-01')));
        self::assertEquals(new DateTimeImmutable('2026-01-02'), $subject->observe(new DateTimeImmutable('2026-01-02')));
    }

    public function testRemembersTheEarliestDayEvenWhenFactsComeOutOfOrder(): void
    {
        $subject = new DayTracker('stub', false);

        self::assertNull($subject->earliest());

        $subject->observe(new DateTimeImmutable('2026-01-03'));
        $subject->observe(new DateTimeImmutable('2026-01-01'));
        $subject->observe(new DateTimeImmutable('2026-01-02'));

        self::assertEquals(new DateTimeImmutable('2026-01-01'), $subject->earliest());
    }

    public function testAnUnorderedProviderMayGoBackToAnEarlierDay(): void
    {
        $subject = new DayTracker('stub', false);
        $subject->observe(new DateTimeImmutable('2026-01-03'));

        self::assertNull($subject->observe(new DateTimeImmutable('2026-01-01')));
    }

    public function testAProviderThatPromisedItsOrderMayAddADayItNeverEmittedBefore(): void
    {
        $subject = new DayTracker('stub', true);
        $subject->observe(new DateTimeImmutable('2026-01-03'));

        self::assertNull($subject->observe(new DateTimeImmutable('2026-01-01')));
    }

    public function testAProviderThatPromisedItsOrderMayNotReturnToADayItHasLeft(): void
    {
        $subject = new DayTracker('stub', true);
        $subject->observe(new DateTimeImmutable('2026-01-01'));
        $subject->observe(new DateTimeImmutable('2026-01-03'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Provider "stub" promised to emit days in order but returned to 2026-01-01 after 2026-01-03.');

        $subject->observe(new DateTimeImmutable('2026-01-01'));
    }
}
