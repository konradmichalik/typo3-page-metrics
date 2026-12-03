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
use KonradMichalik\Typo3PageMetrics\Import\PageAggregate;
use PHPUnit\Framework\TestCase;

use function count;

/**
 * PageAggregateTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class PageAggregateTest extends TestCase
{
    public function testFactsWithTheSameKeyAreSummed(): void
    {
        $subject = new PageAggregate();
        $day = new DateTimeImmutable('2026-01-02');

        $subject->add(2, 0, $day, 'hits', '', 3);
        $subject->add(2, 0, $day, 'hits', '', 4);

        self::assertCount(1, $subject);
        self::assertSame(7, $subject->byDay()[0][0]['value']);
    }

    public function testPageLanguageMetricAndDimensionEachKeepTheirOwnRow(): void
    {
        $subject = new PageAggregate();
        $day = new DateTimeImmutable('2026-01-02');

        $subject->add(2, 0, $day, 'hits', '', 1);
        $subject->add(3, 0, $day, 'hits', '', 1);
        $subject->add(2, 1, $day, 'hits', '', 1);
        $subject->add(2, 0, $day, 'visits', '', 1);
        $subject->add(2, 0, $day, 'hits', 'via_redirect', 1);

        self::assertCount(5, $subject);
    }

    public function testDaysComeOutOldestFirstWhateverTheOrderTheFactsWentIn(): void
    {
        $subject = new PageAggregate();

        $subject->add(2, 0, new DateTimeImmutable('2026-01-03'), 'hits', '', 1);
        $subject->add(2, 0, new DateTimeImmutable('2026-01-01'), 'hits', '', 1);
        $subject->add(3, 0, new DateTimeImmutable('2026-01-03'), 'hits', '', 1);

        $days = array_map(
            static fn (array $rows): array => [$rows[0]['date']->format('Y-m-d'), count($rows)],
            $subject->byDay(),
        );

        self::assertSame([['2026-01-01', 1], ['2026-01-03', 2]], $days);
    }
}
