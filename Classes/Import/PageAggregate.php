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

use function array_values;
use function implode;
use function ksort;

/**
 * PageAggregate.
 *
 * One import run's facts per page, summed in memory before anything is
 * written: two source URLs can land on the same page and day, and upsert() is
 * a set operation, so the second would replace the first rather than add to it.
 *
 * An object because a by-value array is copied in full on every new key, and
 * by-reference parameters are forbidden by the static analysis.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class PageAggregate
{
    /**
     * @var array<string, array{pageUid: int, languageUid: int, date: DateTimeImmutable, metric: string, dimension: string, value: int}>
     */
    private array $rows = [];

    public function add(int $pageUid, int $languageUid, DateTimeImmutable $date, string $metric, string $dimension, int $value): void
    {
        $key = implode('|', [$date->format('Y-m-d'), $pageUid, $languageUid, $metric, $dimension]);

        if (isset($this->rows[$key])) {
            $this->rows[$key]['value'] += $value;

            return;
        }

        $this->rows[$key] = [
            'pageUid' => $pageUid,
            'languageUid' => $languageUid,
            'date' => $date,
            'metric' => $metric,
            'dimension' => $dimension,
            'value' => $value,
        ];
    }

    /**
     * Removes and returns the days before $before, one batch per day, oldest
     * first, which is the unit an import commits in. All days when null.
     *
     * @return list<list<array{pageUid: int, languageUid: int, date: DateTimeImmutable, metric: string, dimension: string, value: int}>>
     */
    public function drain(?DateTimeImmutable $before = null): array
    {
        $byDay = [];

        foreach ($this->rows as $key => $row) {
            if (null !== $before && $row['date'] >= $before) {
                continue;
            }

            $byDay[$row['date']->format('Y-m-d')][] = $row;
            unset($this->rows[$key]);
        }

        ksort($byDay);

        return array_values($byDay);
    }
}
