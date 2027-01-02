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

namespace KonradMichalik\Typo3PageMetrics\Tests\Functional\Persistence;

use DateTimeImmutable;
use KonradMichalik\Typo3PageMetrics\Domain\Enum\{AnnotationCategory, UnresolvedReason};
use KonradMichalik\Typo3PageMetrics\Domain\ValueObject\{Annotation, DateRange, RecordReference};
use KonradMichalik\Typo3PageMetrics\Persistence\{AnnotationRepository, BotAgentDailyRepository, DailyMetricsRepository, ImportStateRepository, RecordDailyMetricsRepository, RetentionPruner, UnresolvedUrlRepository};
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

use function array_map;

/**
 * RetentionPrunerTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class RetentionPrunerTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['konradmichalik/typo3-page-metrics'];

    private RetentionPruner $subject;

    private DateTimeImmutable $cutoff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = $this->get(RetentionPruner::class);
        $this->cutoff = new DateTimeImmutable('-10 days today');
    }

    public function testRemovesRowsBeforeTheCutoffFromEveryFactTableAndKeepsTheCutoffDay(): void
    {
        $expired = new DateTimeImmutable('-11 days today');
        $record = new RecordReference('tx_news_domain_model_news', 7);

        foreach ([$expired, $this->cutoff] as $day) {
            $this->get(DailyMetricsRepository::class)->upsert(2, 0, 'stub', $day, 'stub.hits', 1);
            $this->get(RecordDailyMetricsRepository::class)->upsert($record, 0, 'stub', $day, 'stub.hits', 1);
            $this->get(BotAgentDailyRepository::class)->upsert('main', 2, 0, 'ai_crawler', 'GPTBot', $day, 1, 0);
            $this->get(UnresolvedUrlRepository::class)->record('stub', $day, 'https://example.com/gone', 'stub.hits', UnresolvedReason::Unknown, 1, 100);
            $this->get(AnnotationRepository::class)->upsert('main', 'stub', new Annotation('a'.$day->format('md'), $day, 'Release'));
        }

        $this->subject->pruneBefore($this->cutoff);

        $kept = [$this->cutoff->format('Y-m-d')];
        foreach (['daily', 'record_daily', 'bot_agent_daily', 'unresolved', 'annotation'] as $table) {
            self::assertSame($kept, $this->datesIn('tx_typo3pagemetrics_'.$table), $table);
        }
    }

    public function testKeepsAnAnnotationBandThatReachesIntoTheWindow(): void
    {
        $annotations = $this->get(AnnotationRepository::class);
        $expired = new DateTimeImmutable('-20 days today');

        $annotations->upsert('main', 'stub', new Annotation('single', $expired, 'Over'));
        $annotations->upsert('main', 'stub', new Annotation('ended', $expired, 'Over too', AnnotationCategory::Release, new DateTimeImmutable('-15 days today')));
        $annotations->upsert('main', 'stub', new Annotation('running', $expired, 'Still on', AnnotationCategory::Release, new DateTimeImmutable('-5 days today')));

        $this->subject->pruneBefore($this->cutoff);

        $ids = $this->get(ConnectionPool::class)
            ->getQueryBuilderForTable('tx_typo3pagemetrics_annotation')
            ->select('annotation_id')
            ->from('tx_typo3pagemetrics_annotation')
            ->executeQuery()
            ->fetchFirstColumn();

        self::assertSame(['running'], $ids);
    }

    public function testNeverTouchesAnnotationsAnEditorWrote(): void
    {
        $this->get(ConnectionPool::class)
            ->getConnectionForTable('tx_typo3pagemetrics_manual_annotation')
            ->insert('tx_typo3pagemetrics_manual_annotation', [
                'pid' => 0,
                'site_identifier' => 'main',
                'date' => (new DateTimeImmutable('-30 days today'))->getTimestamp(),
                'text' => 'Relaunch',
            ]);

        $this->subject->pruneBefore($this->cutoff);

        self::assertSame(1, (int) $this->get(ConnectionPool::class)
            ->getQueryBuilderForTable('tx_typo3pagemetrics_manual_annotation')
            ->count('uid')
            ->from('tx_typo3pagemetrics_manual_annotation')
            ->executeQuery()
            ->fetchOne());
    }

    public function testMovesTheCoveredWindowPastTheCutoffSoPrunedDaysAreNotDrawnAsZero(): void
    {
        $state = $this->get(ImportStateRepository::class);
        $state->markImported('stub', 'main', new DateTimeImmutable('yesterday'), new DateRange(new DateTimeImmutable('-400 days today'), new DateTimeImmutable('today')), true);

        $this->subject->pruneBefore($this->cutoff);

        $window = $state->getCoverage('stub', 'main');
        self::assertNotNull($window);
        self::assertEquals($this->cutoff, $window->from);
        self::assertEquals(new DateTimeImmutable('today'), $window->until);
    }

    public function testLeavesAWindowThatEndedBeforeTheCutoffAsItIs(): void
    {
        // Emptying it would make it unknown, which masks nothing, and the
        // days after it would be drawn as zero instead of as a gap.
        $state = $this->get(ImportStateRepository::class);
        $window = new DateRange(new DateTimeImmutable('-400 days today'), new DateTimeImmutable('-300 days today'));
        $state->markImported('stale', 'main', new DateTimeImmutable('yesterday'), $window, true);

        $this->subject->pruneBefore($this->cutoff);

        self::assertEquals($window, $state->getCoverage('stale', 'main'));
    }

    /**
     * @return list<string>
     */
    private function datesIn(string $table): array
    {
        return array_map(
            static fn (mixed $date): string => (string) $date,
            $this->get(ConnectionPool::class)
                ->getQueryBuilderForTable($table)
                ->select('date')
                ->from($table)
                ->orderBy('date')
                ->executeQuery()
                ->fetchFirstColumn(),
        );
    }
}
