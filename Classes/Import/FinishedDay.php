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

namespace KonradMichalik\Typo3PageMetrics\Import;

use DateTimeImmutable;
use KonradMichalik\Typo3PageMetrics\Domain\ValueObject\RecordReference;

/**
 * FinishedDay.
 *
 * One day's page and record rows, handed to the import to write as soon as
 * nothing more can be added to that day. $earliestWithData is the earliest day
 * the provider has returned anything for so far.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class FinishedDay
{
    /**
     * @param list<array{pageUid: int, languageUid: int, date: DateTimeImmutable, metric: string, dimension: string, value: int}>            $rows
     * @param list<array{record: RecordReference, languageUid: int, date: DateTimeImmutable, metric: string, dimension: string, value: int}> $records
     */
    public function __construct(
        public array $rows,
        public array $records,
        public DateTimeImmutable $earliestWithData,
    ) {}
}
