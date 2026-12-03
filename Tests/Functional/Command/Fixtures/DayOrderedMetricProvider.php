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

namespace KonradMichalik\Typo3PageMetrics\Tests\Functional\Command\Fixtures;

use DateTimeImmutable;
use KonradMichalik\Typo3PageMetrics\Domain\Enum\MetricUnit;
use KonradMichalik\Typo3PageMetrics\Domain\ValueObject\{DateRange, MetricDefinition, UrlMetric};
use KonradMichalik\Typo3PageMetrics\Provider\DayOrderedMetricProviderInterface;
use RuntimeException;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Site\Entity\Site;

use function count;

/**
 * DayOrderedMetricProvider.
 *
 * Emits one fact per given day, in the order given, and counts the rows
 * already in the daily table each time the consumer asks for the next one.
 * That count is taken from inside fetch(), before the command has reached
 * the end of its read, which is what makes "a finished day was written while
 * the provider was still running" observable from a test at all.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class DayOrderedMetricProvider implements DayOrderedMetricProviderInterface
{
    /**
     * Rows in the daily table once the consumer had taken each day, in
     * emission order.
     *
     * @var list<int>
     */
    public array $rowsSeenPerDay = [];

    /**
     * @param list<DateTimeImmutable> $days
     * @param positive-int|null       $throwAfterDays stop the read partway through, the way an unreachable API does
     */
    public function __construct(
        private readonly array $days,
        private readonly ConnectionPool $connectionPool,
        private readonly ?int $throwAfterDays,
    ) {}

    public function getIdentifier(): string
    {
        return 'ordered';
    }

    public function supports(Site $site): bool
    {
        return true;
    }

    public function getMetricDefinitions(): array
    {
        return [new MetricDefinition('ordered.hits', 'Hits', 'Ordered hits.', 'actions-view', MetricUnit::Count, 1, '#57606a')];
    }

    public function getRateMetricDefinitions(): array
    {
        return [];
    }

    public function getExternalLink(Site $site, string $pageUrl, DateRange $range): ?string
    {
        return null;
    }

    public function fetch(Site $site, DateRange $range): iterable
    {
        $emitted = 0;

        foreach ($this->days as $day) {
            yield new UrlMetric('https://example.com/about', $day, 'ordered.hits', 1);

            $this->rowsSeenPerDay[] = (int) $this->connectionPool
                ->getQueryBuilderForTable('tx_typo3pagemetrics_daily')
                ->count('uid')
                ->from('tx_typo3pagemetrics_daily')
                ->executeQuery()
                ->fetchOne();

            if (++$emitted === $this->throwAfterDays && $emitted < count($this->days)) {
                throw new RuntimeException('Simulated provider failure partway through the range.', 1764700002);
            }
        }
    }
}
