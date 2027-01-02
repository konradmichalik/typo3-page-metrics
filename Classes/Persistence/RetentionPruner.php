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

namespace KonradMichalik\Typo3PageMetrics\Persistence;

use DateTimeImmutable;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * RetentionPruner.
 *
 * Removes what the import wrote before the retention window. The annotations
 * an editor wrote are not touched.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class RetentionPruner
{
    private const array FACT_TABLES = [
        'tx_typo3pagemetrics_daily',
        'tx_typo3pagemetrics_record_daily',
        'tx_typo3pagemetrics_bot_agent_daily',
        'tx_typo3pagemetrics_unresolved',
    ];

    private const string ANNOTATION_TABLE = 'tx_typo3pagemetrics_annotation';

    public function __construct(
        private ConnectionPool $connectionPool,
        private ImportStateRepository $importStateRepository,
    ) {}

    /**
     * Removes every row dated before $cutoff, the cutoff day itself stays.
     */
    public function pruneBefore(DateTimeImmutable $cutoff): void
    {
        $day = $cutoff->format('Y-m-d');

        foreach (self::FACT_TABLES as $table) {
            $this->pruneFacts($table, $day);
        }

        $this->pruneAnnotations($day);
        $this->importStateRepository->raiseCoveredFrom($cutoff);
    }

    /**
     * One delete per day, like the import commits: the first run after an
     * upgrade can face years of rows, and one statement over all of them holds
     * a very large undo log and its locks.
     */
    private function pruneFacts(string $table, string $cutoff): void
    {
        $select = $this->connectionPool->getQueryBuilderForTable($table);
        $dates = $select
            ->select('date')
            ->distinct()
            ->from($table)
            ->where($select->expr()->lt('date', $select->createNamedParameter($cutoff)))
            ->orderBy('date')
            ->executeQuery()
            ->fetchFirstColumn();

        foreach ($dates as $date) {
            $delete = $this->connectionPool->getQueryBuilderForTable($table);
            $delete
                ->delete($table)
                ->where($delete->expr()->eq('date', $delete->createNamedParameter($date)))
                ->executeStatement();
        }
    }

    /**
     * A band that still reaches into the window stays whole.
     */
    private function pruneAnnotations(string $cutoff): void
    {
        $delete = $this->connectionPool->getQueryBuilderForTable(self::ANNOTATION_TABLE);
        $delete
            ->delete(self::ANNOTATION_TABLE)
            ->where(
                $delete->expr()->lt('date', $delete->createNamedParameter($cutoff)),
                $delete->expr()->or(
                    $delete->expr()->isNull('date_until'),
                    $delete->expr()->lt('date_until', $delete->createNamedParameter($cutoff)),
                ),
            )
            ->executeStatement();
    }
}
