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

namespace KonradMichalik\Typo3PageMetrics\Tests\Functional\Command;

use DateTimeImmutable;
use KonradMichalik\Typo3PageMetrics\Analysis\Taxonomy\Bucket;
use KonradMichalik\Typo3PageMetrics\Command\ImportCommand;
use KonradMichalik\Typo3PageMetrics\Configuration\SiteConfigurationReader;
use KonradMichalik\Typo3PageMetrics\Domain\ValueObject\{Annotation, DateRange, RecordReference, UrlMetric};
use KonradMichalik\Typo3PageMetrics\Persistence\{AnnotationRepository, DailyMetricsRepository, ImportStateRepository, RecordDailyMetricsRepository, RetentionPruner, UnresolvedUrlRepository};
use KonradMichalik\Typo3PageMetrics\Provider\{AnnotationProviderInterface, MetricProviderInterface};
use KonradMichalik\Typo3PageMetrics\Resolver\Resolver;
use KonradMichalik\Typo3PageMetrics\Service\BotAgentDetailCollector;
use KonradMichalik\Typo3PageMetrics\Tests\Functional\Command\Fixtures\{BotAwareFailingMetricProvider, BotAwareStubMetricProvider, DayOrderedBotAwareMetricProvider, DayOrderedMetricProvider, FailingOnDateDailyMetricsRepository, PartiallyFailingAnnotationProvider, PartiallyFailingMetricProvider, StubAnnotationProvider, StubMetricProvider, UnsupportedAnnotationProvider, UnsupportedMetricProvider};
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

use function array_map;
use function sprintf;

/**
 * ImportCommandTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ImportCommandTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['redirects'];
    protected array $testExtensionsToLoad = ['konradmichalik/typo3-page-metrics'];

    private DailyMetricsRepository $dailyMetricsRepository;
    private UnresolvedUrlRepository $unresolvedUrlRepository;
    private ImportStateRepository $importStateRepository;
    private AnnotationRepository $annotationRepository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__.'/Fixtures/pages.csv');

        // TYPO3 v14's testing-framework 9.x dropped SiteBasedTestTrait; the
        // core SiteWriter service is the direct replacement for building and
        // persisting a site configuration in functional tests.
        $this->get(SiteWriter::class)->write('main', [
            'rootPageId' => 1,
            'base' => 'https://example.com/',
            'languages' => [
                0 => [
                    'title' => 'English',
                    'enabled' => true,
                    'languageId' => 0,
                    'base' => '/',
                    'locale' => 'en_US.UTF-8',
                    'navigationTitle' => 'English',
                    'flag' => 'us',
                ],
            ],
            'errorHandling' => [],
            'routes' => [],
            'pageMetrics' => ['enabled' => true, 'retentionDays' => 5],
        ]);

        $this->dailyMetricsRepository = $this->get(DailyMetricsRepository::class);
        $this->unresolvedUrlRepository = $this->get(UnresolvedUrlRepository::class);
        $this->importStateRepository = $this->get(ImportStateRepository::class);
        $this->annotationRepository = $this->get(AnnotationRepository::class);
    }

    public function testImportsResolvedMetricsIntoTheDailyTable(): void
    {
        $today = new DateTimeImmutable('today');
        $stub = new StubMetricProvider([new UrlMetric('https://example.com/about', $today, 'stub.hits', 42)]);

        $exitCode = $this->runImport([$stub]);

        self::assertSame(Command::SUCCESS, $exitCode);
        $series = $this->dailyMetricsRepository->dailySeries(2, 0, 'stub.hits', new DateRange($today, $today));
        self::assertSame([$today->format('Y-m-d') => 42], $series);
    }

    public function testRecordsUnresolvedUrlsSeparately(): void
    {
        $today = new DateTimeImmutable('today');
        $stub = new StubMetricProvider([new UrlMetric('https://example.com/gone-page', $today, 'stub.hits', 7)]);

        $this->runImport([$stub]);

        $count = (int) $this->get(ConnectionPool::class)
            ->getQueryBuilderForTable('tx_typo3pagemetrics_unresolved')
            ->count('uid')
            ->from('tx_typo3pagemetrics_unresolved')
            ->executeQuery()
            ->fetchOne();

        self::assertSame(1, $count);
    }

    public function testADayOfADayOrderedProviderIsWrittenAsSoonAsTheProviderHasMovedOn(): void
    {
        // The count is taken from inside fetch(): a day already in the table
        // by then was not held back until the whole range had been read.
        $provider = new DayOrderedMetricProvider($this->daysAgo(3, 2, 1), $this->get(ConnectionPool::class), null);

        $exitCode = $this->runImport([$provider]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertSame([0, 1, 2], $provider->rowsSeenPerDay);
        self::assertSame(3, $this->countDailyRows());
    }

    public function testAFailureMidRangeLeavesTheCursorOnTheLastFullyWrittenDay(): void
    {
        $provider = new DayOrderedMetricProvider($this->daysAgo(4, 3, 2, 1), $this->get(ConnectionPool::class), 3);

        $exitCode = $this->runImport([$provider]);

        self::assertSame(Command::FAILURE, $exitCode);
        // The third day was still open when the provider failed: the only one
        // read and not written.
        self::assertSame(2, $this->countDailyRows());
        self::assertEquals(new DateTimeImmutable('-3 days today'), $this->importStateRepository->getLastImportedDate('ordered', 'main'));
    }

    public function testADayOrderedProviderThatReturnsToADayItHasLeftStopsTheImport(): void
    {
        $provider = new DayOrderedMetricProvider($this->daysAgo(3, 2, 3), $this->get(ConnectionPool::class), null);

        $exitCode = $this->runImport([$provider]);

        self::assertSame(Command::FAILURE, $exitCode);
        // The day it left was written whole, and the late fact for it never
        // got to replace that total with a part of it.
        self::assertSame(1, $this->countDailyRows());
        self::assertEquals(new DateTimeImmutable('-3 days today'), $this->importStateRepository->getLastImportedDate('ordered', 'main'));
    }

    public function testRowsOlderThanTheRetentionWindowAreRemovedAfterASuccessfulImport(): void
    {
        // The site is configured with retentionDays = 5.
        $this->dailyMetricsRepository->upsert(2, 0, 'stub', new DateTimeImmutable('-30 days today'), 'stub.hits', 1);
        $stub = new StubMetricProvider([new UrlMetric('https://example.com/about', new DateTimeImmutable('today'), 'stub.hits', 4)]);

        $exitCode = $this->runImport([$stub]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertSame(1, $this->countDailyRows());
    }

    public function testTheLongestRetentionOfAnySiteDecidesWhatIsRemoved(): void
    {
        // The daily table carries no site, so a row of the first site (5 days)
        // may not go while the second one (60 days) still wants it.
        $this->writeSecondSite(60);
        $this->dailyMetricsRepository->upsert(2, 0, 'stub', new DateTimeImmutable('-30 days today'), 'stub.hits', 1);
        $this->dailyMetricsRepository->upsert(2, 0, 'stub', new DateTimeImmutable('-70 days today'), 'stub.hits', 1);

        $this->runImport([new StubMetricProvider([])]);

        self::assertSame(1, $this->countDailyRows());
    }

    public function testNothingIsRemovedWhenAProviderFailed(): void
    {
        $this->dailyMetricsRepository->upsert(2, 0, 'stub', new DateTimeImmutable('-30 days today'), 'stub.hits', 1);

        $exitCode = $this->runImport([new PartiallyFailingMetricProvider('main', [])]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertSame(1, $this->countDailyRows());
    }

    public function testUrlsThatAreNotHttpOrHttpsAreNeitherCountedNorRecorded(): void
    {
        // The leading space is stripped by the browser before it reads the scheme.
        $today = new DateTimeImmutable('today');
        $stub = new StubMetricProvider([
            new UrlMetric('javascript://example.com/%0aalert(1)', $today, 'stub.hits', 1),
            new UrlMetric('JavaScript://example.com/%0aalert(1)', $today, 'stub.hits', 1),
            new UrlMetric(' javascript://example.com/%0aalert(1)', $today, 'stub.hits', 1),
            new UrlMetric('data://example.com/about', $today, 'stub.hits', 1),
            new UrlMetric('//example.com/about', $today, 'stub.hits', 1),
        ]);

        $this->runImport([$stub]);

        $unresolved = (int) $this->get(ConnectionPool::class)
            ->getQueryBuilderForTable('tx_typo3pagemetrics_unresolved')
            ->count('uid')
            ->from('tx_typo3pagemetrics_unresolved')
            ->executeQuery()
            ->fetchOne();

        self::assertSame(0, $unresolved);
        self::assertSame([$today->format('Y-m-d') => 0], $this->dailyMetricsRepository->dailySeries(2, 0, 'stub.hits', new DateRange($today, $today)));
        self::assertNull($this->importStateRepository->getCoverage('stub', 'main'));
    }

    public function testAnUppercaseHttpsSchemeIsStillImported(): void
    {
        $today = new DateTimeImmutable('today');
        $stub = new StubMetricProvider([new UrlMetric('HTTPS://example.com/about', $today, 'stub.hits', 5)]);

        $this->runImport([$stub]);

        $series = $this->dailyMetricsRepository->dailySeries(2, 0, 'stub.hits', new DateRange($today, $today));
        self::assertSame([$today->format('Y-m-d') => 5], $series);
    }

    public function testSecondRunOnTheSameDayReprocessesTodaysPartialData(): void
    {
        // Today is only ever marked as "last complete day minus one" (see
        // testFirstRunMarksYesterdayNotTodayAsTheLastImportedDate below), so
        // a same-day rerun must revisit today rather than freezing it at
        // whatever partial value the first (e.g. early-morning) run saw.
        $today = new DateTimeImmutable('today');
        $firstStub = new StubMetricProvider([new UrlMetric('https://example.com/about', $today, 'stub.hits', 10)]);
        $this->runImport([$firstStub]);

        $secondStub = new StubMetricProvider([new UrlMetric('https://example.com/about', $today, 'stub.hits', 999)]);
        $this->runImport([$secondStub]);

        $series = $this->dailyMetricsRepository->dailySeries(2, 0, 'stub.hits', new DateRange($today, $today));
        self::assertSame([$today->format('Y-m-d') => 999], $series);
    }

    public function testFirstRunMarksYesterdayNotTodayAsTheLastImportedDate(): void
    {
        $today = new DateTimeImmutable('today');
        $stub = new StubMetricProvider([new UrlMetric('https://example.com/about', $today, 'stub.hits', 10)]);
        $this->runImport([$stub]);

        $lastImported = $this->importStateRepository->getLastImportedDate('stub', 'main');

        self::assertSame($today->modify('-1 day')->format('Y-m-d'), $lastImported?->format('Y-m-d'));
    }

    public function testTheCoveredWindowStartsWhereTheDataDoesNotWhereTheRequestDid(): void
    {
        // retentionDays defaults to 400, so the run asks for well over a
        // year. The provider only has the last few days, and claiming an
        // answer for the 390-odd days before that would draw them as a flat
        // zero on any 90-day chart.
        $today = new DateTimeImmutable('today');
        $stub = new StubMetricProvider([
            new UrlMetric('https://example.com/about', $today->modify('-3 days'), 'stub.hits', 4),
            new UrlMetric('https://example.com/about', $today, 'stub.hits', 7),
        ]);

        $this->runImport([$stub]);

        $coverage = $this->importStateRepository->getCoverage('stub', 'main');

        self::assertNotNull($coverage);
        self::assertSame($today->modify('-3 days')->format('Y-m-d'), $coverage->from->format('Y-m-d'));
        self::assertSame($today->format('Y-m-d'), $coverage->until->format('Y-m-d'));
    }

    public function testAProviderThatReturnsNothingEstablishesNoCoveredWindow(): void
    {
        // An empty answer and an empty history are indistinguishable here,
        // and an unknown window masks nothing rather than blanking a chart.
        $this->runImport([new StubMetricProvider([])]);

        self::assertNull($this->importStateRepository->getCoverage('stub', 'main'));
        // The resume cursor still advances, so the import is unaffected.
        self::assertNotNull($this->importStateRepository->getLastImportedDate('stub', 'main'));
    }

    public function testAnEmptyRunLeavesAnAlreadyKnownWindowIntact(): void
    {
        $today = new DateTimeImmutable('today');
        $this->runImport([new StubMetricProvider([new UrlMetric('https://example.com/about', $today->modify('-5 days'), 'stub.hits', 3)])]);

        $this->runImport([new StubMetricProvider([])], true);

        self::assertSame(
            $today->modify('-5 days')->format('Y-m-d'),
            $this->importStateRepository->getCoverage('stub', 'main')?->from->format('Y-m-d'),
        );
    }

    public function testForceReimportsEvenWhenAlreadyImportedToday(): void
    {
        $today = new DateTimeImmutable('today');
        $firstStub = new StubMetricProvider([new UrlMetric('https://example.com/about', $today, 'stub.hits', 10)]);
        $this->runImport([$firstStub]);

        $secondStub = new StubMetricProvider([new UrlMetric('https://example.com/about', $today, 'stub.hits', 999)]);
        $this->runImport([$secondStub], true);

        $series = $this->dailyMetricsRepository->dailySeries(2, 0, 'stub.hits', new DateRange($today, $today));
        self::assertSame([$today->format('Y-m-d') => 999], $series);
    }

    public function testTwoUrlsResolvingToTheSamePageAndDaySumInsteadOfOverwriting(): void
    {
        $today = new DateTimeImmutable('today');
        $stub = new StubMetricProvider([
            new UrlMetric('https://example.com/about', $today, 'stub.hits', 10),
            new UrlMetric('https://example.com/about?utm_source=x', $today, 'stub.hits', 7),
        ]);

        $this->runImport([$stub]);

        $series = $this->dailyMetricsRepository->dailySeries(2, 0, 'stub.hits', new DateRange($today, $today));
        self::assertSame([$today->format('Y-m-d') => 17], $series);
    }

    public function testResolvingThroughARedirectAlsoWritesAViaRedirectDimensionRow(): void
    {
        $this->importCSVDataSet(__DIR__.'/Fixtures/sys_redirect.csv');
        $today = new DateTimeImmutable('today');
        $stub = new StubMetricProvider([new UrlMetric('https://example.com/old-about', $today, 'stub.hits', 15)]);

        $this->runImport([$stub]);

        $plain = $this->dailyMetricsRepository->dailySeries(2, 0, 'stub.hits', new DateRange($today, $today));
        $viaRedirect = $this->dailyMetricsRepository->dailySeries(2, 0, 'stub.hits', new DateRange($today, $today), 'via_redirect');
        self::assertSame([$today->format('Y-m-d') => 15], $plain);
        self::assertSame([$today->format('Y-m-d') => 15], $viaRedirect);
    }

    public function testResolvingDirectlyDoesNotWriteAViaRedirectDimensionRow(): void
    {
        $today = new DateTimeImmutable('today');
        $stub = new StubMetricProvider([new UrlMetric('https://example.com/about', $today, 'stub.hits', 10)]);

        $this->runImport([$stub]);

        $viaRedirect = $this->dailyMetricsRepository->dailySeries(2, 0, 'stub.hits', new DateRange($today, $today), 'via_redirect');
        self::assertSame([$today->format('Y-m-d') => 0], $viaRedirect);
    }

    public function testADimensionedMetricIsNeverCountedIntoTheHeadlineTotal(): void
    {
        // The whole reason the channel split needs no schema change: the
        // aggregate is keyed by dimension, so a row that names one lands
        // beside the headline instead of in it. The headline stays the total
        // the tile shows, and the parts stay parts.
        $today = new DateTimeImmutable('today');
        $stub = new StubMetricProvider([
            new UrlMetric('https://example.com/about', $today, 'stub.hits', 10),
            new UrlMetric('https://example.com/about', $today, 'stub.hits', 6, 'channel:search'),
            new UrlMetric('https://example.com/about', $today, 'stub.hits', 4, 'channel:direct'),
        ]);

        $this->runImport([$stub]);

        $range = new DateRange($today, $today);
        self::assertSame([$today->format('Y-m-d') => 10], $this->dailyMetricsRepository->dailySeries(2, 0, 'stub.hits', $range));
        self::assertSame([$today->format('Y-m-d') => 6], $this->dailyMetricsRepository->dailySeries(2, 0, 'stub.hits', $range, 'channel:search'));
        self::assertSame([$today->format('Y-m-d') => 4], $this->dailyMetricsRepository->dailySeries(2, 0, 'stub.hits', $range, 'channel:direct'));
    }

    public function testADimensionedMetricDoesNotInflateTheViaRedirectShare(): void
    {
        // via_redirect is a share of the headline, so it may only ever be
        // fed by the headline. Deriving it from a dimensioned row as well
        // would count the same visits twice and let the share exceed 100%.
        $this->importCSVDataSet(__DIR__.'/Fixtures/sys_redirect.csv');
        $today = new DateTimeImmutable('today');
        $stub = new StubMetricProvider([
            new UrlMetric('https://example.com/old-about', $today, 'stub.hits', 15),
            new UrlMetric('https://example.com/old-about', $today, 'stub.hits', 5, 'channel:search'),
        ]);

        $this->runImport([$stub]);

        $range = new DateRange($today, $today);
        self::assertSame([$today->format('Y-m-d') => 15], $this->dailyMetricsRepository->dailySeries(2, 0, 'stub.hits', $range, 'via_redirect'));
    }

    public function testAnUnresolvedUrlIsRecordedFromItsHeadlineRowOnly(): void
    {
        // record() is idempotent on (provider, date, url_hash, metric), and a
        // dimensioned row carries the same four: it would overwrite the
        // total the headline recorded with a part of it and say nothing new.
        $today = new DateTimeImmutable('today');
        $stub = new StubMetricProvider([
            new UrlMetric('https://example.com/gone-page', $today, 'stub.hits', 7),
            new UrlMetric('https://example.com/gone-page', $today, 'stub.hits', 3, 'channel:search'),
        ]);

        $this->runImport([$stub]);

        $rows = $this->get(ConnectionPool::class)
            ->getQueryBuilderForTable('tx_typo3pagemetrics_unresolved')
            ->select('value')
            ->from('tx_typo3pagemetrics_unresolved')
            ->executeQuery()
            ->fetchAllAssociative();

        self::assertCount(1, $rows);
        self::assertSame(7, (int) $rows[0]['value']);
    }

    public function testOneSitesProviderFailureDoesNotAbortImportForOtherSites(): void
    {
        $this->get(SiteWriter::class)->write('other', [
            'rootPageId' => 10,
            'base' => 'https://other.example.com/',
            'languages' => [
                0 => [
                    'title' => 'English',
                    'enabled' => true,
                    'languageId' => 0,
                    'base' => '/',
                    'locale' => 'en_US.UTF-8',
                    'navigationTitle' => 'English',
                    'flag' => 'us',
                ],
            ],
            'errorHandling' => [],
            'routes' => [],
            'pageMetrics' => ['enabled' => true, 'retentionDays' => 5],
        ]);

        $today = new DateTimeImmutable('today');
        $provider = new PartiallyFailingMetricProvider('other', [new UrlMetric('https://example.com/about', $today, 'partial.hits', 5)]);

        $exitCode = $this->runImport([$provider]);

        self::assertSame(Command::FAILURE, $exitCode);
        $series = $this->dailyMetricsRepository->dailySeries(2, 0, 'partial.hits', new DateRange($today, $today));
        self::assertSame([$today->format('Y-m-d') => 5], $series);
    }

    public function testImportsAnnotationsForTheSiteRegardlessOfMetricProviders(): void
    {
        $annotation = new Annotation('1', new DateTimeImmutable('today'), 'Release 2.0');
        $annotationProvider = new StubAnnotationProvider([$annotation]);

        $exitCode = $this->runImport([], false, [$annotationProvider]);

        self::assertSame(Command::SUCCESS, $exitCode);
        $stored = $this->annotationRepository->forSiteAndRange('main', new DateRange(
            (new DateTimeImmutable('today'))->modify('-5 days'),
            new DateTimeImmutable('today'),
        ));
        self::assertCount(1, $stored);
        self::assertSame('Release 2.0', $stored[0]->text);
    }

    public function testAFailingAnnotationProviderDoesNotAbortMetricImportForTheSameSite(): void
    {
        $today = new DateTimeImmutable('today');
        $stub = new StubMetricProvider([new UrlMetric('https://example.com/about', $today, 'stub.hits', 10)]);

        $exitCode = $this->runImport([$stub], false, [new PartiallyFailingAnnotationProvider()]);

        self::assertSame(Command::FAILURE, $exitCode);
        $series = $this->dailyMetricsRepository->dailySeries(2, 0, 'stub.hits', new DateRange($today, $today));
        self::assertSame([$today->format('Y-m-d') => 10], $series);
    }

    public function testSkipsSitesThatHaveNotOptedIn(): void
    {
        $this->writeDisabledSite();
        $today = new DateTimeImmutable('today');
        $stub = new StubMetricProvider([new UrlMetric('https://disabled.example.com/about', $today, 'stub.hits', 42)]);

        $exitCode = $this->runImport([$stub]);

        self::assertSame(Command::SUCCESS, $exitCode);
        // Only "main" was processed, so the opted-out site left no import state.
        self::assertNull($this->importStateRepository->getLastImportedDate('stub', 'disabled'));
        self::assertNotNull($this->importStateRepository->getLastImportedDate('stub', 'main'));
    }

    public function testSkipsProvidersThatDoNotSupportTheSite(): void
    {
        $today = new DateTimeImmutable('today');
        $stub = new StubMetricProvider([new UrlMetric('https://example.com/about', $today, 'stub.hits', 42)]);

        $exitCode = $this->runImport([new UnsupportedMetricProvider(), $stub]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertNull($this->importStateRepository->getLastImportedDate('unsupported', 'main'));
        self::assertNotNull($this->importStateRepository->getLastImportedDate('stub', 'main'));
    }

    public function testSkipsAnnotationProvidersThatDoNotSupportTheSite(): void
    {
        $today = new DateTimeImmutable('today');
        $stub = new StubMetricProvider([new UrlMetric('https://example.com/about', $today, 'stub.hits', 42)]);

        $exitCode = $this->runImport([$stub], false, [new UnsupportedAnnotationProvider()]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertSame([], $this->annotationRepository->forSiteAndRange('main', new DateRange($today->modify('-5 days'), $today)));
    }

    public function testImportsNothingWhenEveryDayUpToTodayIsAlreadyImported(): void
    {
        $today = new DateTimeImmutable('today');
        $this->importStateRepository->markImported('stub', 'main', $today, new DateRange($today->modify('-30 days'), $today), true);
        $stub = new StubMetricProvider([new UrlMetric('https://example.com/about', $today, 'stub.hits', 42)]);

        $exitCode = $this->runImport([$stub]);

        self::assertSame(Command::SUCCESS, $exitCode);
        // dailySeries() zero-fills the range, so "nothing imported" is a 0, not an absent key.
        self::assertSame([$today->format('Y-m-d') => 0], $this->dailyMetricsRepository->dailySeries(2, 0, 'stub.hits', new DateRange($today, $today)));
    }

    public function testFlushesBotAgentDetailForABotAwareProviderAfterItsPersistenceStep(): void
    {
        $today = new DateTimeImmutable('today');
        $stub = new BotAwareStubMetricProvider(
            [new UrlMetric('https://example.com/about', $today, 'bot.ai_crawler', 3)],
            $this->get(BotAgentDetailCollector::class),
            $today,
            'https://example.com/about',
            Bucket::AiCrawler,
            'GPTBot',
        );

        $exitCode = $this->runImport([$stub]);

        self::assertSame(Command::SUCCESS, $exitCode);
        $queryBuilder = $this->get(ConnectionPool::class)->getQueryBuilderForTable('tx_typo3pagemetrics_bot_agent_daily');
        $hits = $queryBuilder
            ->select('hits')
            ->from('tx_typo3pagemetrics_bot_agent_daily')
            ->where(
                $queryBuilder->expr()->eq('page_uid', $queryBuilder->createNamedParameter(2)),
                $queryBuilder->expr()->eq('bucket', $queryBuilder->createNamedParameter('ai_crawler')),
                $queryBuilder->expr()->eq('agent', $queryBuilder->createNamedParameter('GPTBot')),
            )
            ->executeQuery()
            ->fetchOne();

        self::assertSame(1, $hits);
    }

    public function testRunningTheSameLogImportTwiceProducesIdenticalTotalsRatherThanDoubleCounting(): void
    {
        $today = new DateTimeImmutable('today');
        $urlMetric = new UrlMetric('https://example.com/about', $today, 'bot.ai_crawler', 3);
        $collector = $this->get(BotAgentDetailCollector::class);

        $firstRun = new BotAwareStubMetricProvider([$urlMetric], $collector, $today, 'https://example.com/about', Bucket::AiCrawler, 'GPTBot');
        $this->runImport([$firstRun], true);

        $secondRun = new BotAwareStubMetricProvider([$urlMetric], $collector, $today, 'https://example.com/about', Bucket::AiCrawler, 'GPTBot');
        $this->runImport([$secondRun], true);

        $series = $this->dailyMetricsRepository->dailySeries(2, 0, 'bot.ai_crawler', new DateRange($today, $today));
        self::assertSame([$today->format('Y-m-d') => 3], $series);

        $queryBuilder = $this->get(ConnectionPool::class)->getQueryBuilderForTable('tx_typo3pagemetrics_bot_agent_daily');
        $hits = $queryBuilder
            ->select('hits')
            ->from('tx_typo3pagemetrics_bot_agent_daily')
            ->where(
                $queryBuilder->expr()->eq('page_uid', $queryBuilder->createNamedParameter(2)),
                $queryBuilder->expr()->eq('bucket', $queryBuilder->createNamedParameter('ai_crawler')),
                $queryBuilder->expr()->eq('agent', $queryBuilder->createNamedParameter('GPTBot')),
            )
            ->executeQuery()
            ->fetchOne();

        // The collector counts one hit per add() call, not the unrelated
        // stub UrlMetric's value (3, asserted above for the daily-metrics
        // table only) - re-running the same single classified hit must
        // still land on 1, not 2, proving replace-not-add semantics for the
        // bot-agent-daily table too.
        self::assertSame(1, $hits);
    }

    public function testBotAgentDetailIsDrainedPerFinishedDayWhileTheProviderIsStillBeingRead(): void
    {
        $today = new DateTimeImmutable('today');
        $provider = new DayOrderedBotAwareMetricProvider(
            [$today->modify('-2 days'), $today->modify('-1 day'), $today],
            $this->get(BotAgentDetailCollector::class),
            $this->get(ConnectionPool::class),
            null,
        );

        $exitCode = $this->runImport([$provider]);

        self::assertSame(Command::SUCCESS, $exitCode);
        // Two rows per day (the site-wide rollup plus the page-scoped row).
        // Nothing after the first day, then one finished day's worth after
        // each following one: the buffer is emptied as the read proceeds,
        // not once the read is over.
        self::assertSame([0, 2, 4], $provider->rowsSeenPerDay);
        self::assertSame(6, $this->countBotAgentRows());
    }

    public function testBotAgentDetailDrainedBeforeAFailureSurvivesIt(): void
    {
        // The counterpart to the per-day transaction on the fact table: a day
        // the provider finished and handed over is written, and a run that
        // then dies keeps it rather than discarding a complete day's work.
        // Only what was still being read is dropped.
        $today = new DateTimeImmutable('today');
        $provider = new DayOrderedBotAwareMetricProvider(
            [$today->modify('-2 days'), $today->modify('-1 day'), $today],
            $this->get(BotAgentDetailCollector::class),
            $this->get(ConnectionPool::class),
            2,
        );

        $exitCode = $this->runImport([$provider]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertSame(2, $this->countBotAgentRows());
    }

    public function testAProviderThrowingMidFetchLeavesNoBotAgentDetailBehind(): void
    {
        $today = new DateTimeImmutable('today');
        $collector = $this->get(BotAgentDetailCollector::class);
        $failing = new BotAwareFailingMetricProvider($collector, $today, 'https://example.com/about', Bucket::AiCrawler, 'GPTBot');

        // The clean provider runs after the failing one and flushes the very
        // same shared collector: without the catch block's reset(), the
        // failing provider's partial hit would be written out here, under the
        // wrong provider's run.
        $clean = new StubMetricProvider([new UrlMetric('https://example.com/about', $today, 'stub.hits', 10)]);

        $exitCode = $this->runImport([$failing, $clean]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertSame(0, $this->countBotAgentRows());
        // The clean provider itself still imported normally.
        self::assertSame([$today->format('Y-m-d') => 10], $this->dailyMetricsRepository->dailySeries(2, 0, 'stub.hits', new DateRange($today, $today)));
    }

    public function testAProviderThrowingMidFetchLeavesNoBotAgentDetailForTheNextSiteEither(): void
    {
        $this->writeSecondSite();
        $today = new DateTimeImmutable('today');
        $collector = $this->get(BotAgentDetailCollector::class);
        // The hit URL belongs to "main": were it carried into the "other"
        // site's loop iteration, flush() would attribute it to "other".
        $failing = new BotAwareFailingMetricProvider($collector, $today, 'https://example.com/about', Bucket::AiCrawler, 'GPTBot');
        $clean = new StubMetricProvider([new UrlMetric('https://example.com/about', $today, 'stub.hits', 10)]);

        $exitCode = $this->runImport([$failing, $clean]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertSame(0, $this->countBotAgentRows());
    }

    public function testAFailedWriteKeepsTheDaysCommittedBeforeItAndResumesAtTheLastOfThem(): void
    {
        // The import commits one transaction per day, rows and state
        // together, so a write that dies on the final day must leave the
        // earlier days durably imported with the cursor pointing at the last
        // one that actually committed - never past it.
        $today = new DateTimeImmutable('today');
        $stub = new StubMetricProvider([
            new UrlMetric('https://example.com/about', $today->modify('-3 days'), 'stub.hits', 4),
            new UrlMetric('https://example.com/about', $today, 'stub.hits', 7),
        ]);

        $exitCode = $this->runImport([$stub], false, [], new FailingOnDateDailyMetricsRepository($this->get(ConnectionPool::class), $today));

        self::assertSame(Command::FAILURE, $exitCode);
        $series = $this->dailyMetricsRepository->dailySeries(2, 0, 'stub.hits', new DateRange($today->modify('-3 days'), $today));
        self::assertSame(4, $series[$today->modify('-3 days')->format('Y-m-d')]);
        self::assertSame(0, $series[$today->format('Y-m-d')]);
        self::assertSame(
            $today->modify('-3 days')->format('Y-m-d'),
            $this->importStateRepository->getLastImportedDate('stub', 'main')?->format('Y-m-d'),
        );
    }

    public function testAFailedFirstImportCoversOnlyTheDaysItManagedToWrite(): void
    {
        // Without a coverage window ImportCoverage::mask() withholds nothing,
        // so the days this run never reached would be drawn as genuine zeros
        // rather than as gaps. The window has to describe what committed, not
        // what was asked for.
        $today = new DateTimeImmutable('today');
        $stub = new StubMetricProvider([
            new UrlMetric('https://example.com/about', $today->modify('-3 days'), 'stub.hits', 4),
            new UrlMetric('https://example.com/about', $today, 'stub.hits', 7),
        ]);

        $this->runImport([$stub], false, [], new FailingOnDateDailyMetricsRepository($this->get(ConnectionPool::class), $today));

        $coverage = $this->importStateRepository->getCoverage('stub', 'main');
        self::assertNotNull($coverage);
        self::assertSame($today->modify('-3 days')->format('Y-m-d'), $coverage->from->format('Y-m-d'));
        self::assertSame($today->modify('-3 days')->format('Y-m-d'), $coverage->until->format('Y-m-d'));
    }

    public function testAFailedWriteDoesNotMoveTheCursorPastTheDaysItWrote(): void
    {
        $today = new DateTimeImmutable('today');
        $this->importStateRepository->markImported('stub', 'main', $today->modify('-4 days'), null, true);
        $stub = new StubMetricProvider([
            new UrlMetric('https://example.com/about', $today->modify('-3 days'), 'stub.hits', 4),
            new UrlMetric('https://example.com/about', $today, 'stub.hits', 7),
        ]);

        $this->runImport([$stub], false, [], new FailingOnDateDailyMetricsRepository($this->get(ConnectionPool::class), $today));

        self::assertSame(
            $today->modify('-3 days')->format('Y-m-d'),
            $this->importStateRepository->getLastImportedDate('stub', 'main')?->format('Y-m-d'),
        );
    }

    public function testAForcedRunNeverMovesTheCursorBackwards(): void
    {
        // --force re-fetches the whole retention window, so its oldest day
        // commits first. Writing that day's date as the cursor would park it
        // a retention window in the past, and a run that then aborts would
        // leave every following scheduled run re-fetching everything from the
        // provider's API until one completes.
        $today = new DateTimeImmutable('today');
        $this->importStateRepository->markImported('stub', 'main', $today->modify('-1 day'), null, true);
        $stub = new StubMetricProvider([
            new UrlMetric('https://example.com/about', $today->modify('-30 days'), 'stub.hits', 4),
            new UrlMetric('https://example.com/about', $today, 'stub.hits', 7),
        ]);

        $this->runImport([$stub], true, [], new FailingOnDateDailyMetricsRepository($this->get(ConnectionPool::class), $today));

        self::assertSame(
            $today->modify('-1 day')->format('Y-m-d'),
            $this->importStateRepository->getLastImportedDate('stub', 'main')?->format('Y-m-d'),
        );
    }

    public function testUnresolvedUrlsSeenByAFailedRunAreKept(): void
    {
        // Deliberate: unresolved rows are diagnostic, are written outside
        // the per-day transactions, and survive a run whose write phase
        // failed, which is exactly the run whose trail is worth keeping. See
        // the comment at the record() call site in ImportCommand.
        $today = new DateTimeImmutable('today');
        $stub = new StubMetricProvider([
            new UrlMetric('https://example.com/gone-page', $today->modify('-3 days'), 'stub.hits', 7),
            new UrlMetric('https://example.com/about', $today, 'stub.hits', 7),
        ]);

        $this->runImport([$stub], false, [], new FailingOnDateDailyMetricsRepository($this->get(ConnectionPool::class), $today));

        $count = (int) $this->get(ConnectionPool::class)
            ->getQueryBuilderForTable('tx_typo3pagemetrics_unresolved')
            ->count('uid')
            ->from('tx_typo3pagemetrics_unresolved')
            ->executeQuery()
            ->fetchOne();

        self::assertSame(1, $count);
    }

    public function testWritesARecordsOwnRowsBesideThePagesWithoutReplacingThem(): void
    {
        // The same hit is the page's and the record's, deliberately: a page
        // tile means "this page and what it renders below it", a record tile
        // means "this record". A run that wrote only one of the two would
        // make one of those sentences false. This is also what keeps the
        // record table from being written by nobody, which is what it was
        // until the import learned to read the resolution's record.
        // One extra page plus the records, rather than the resolver's whole
        // page fixture, whose root collides with this class's own.
        $this->importCSVDataSet(__DIR__.'/Fixtures/route-enhancer-page.csv');
        $this->importCSVDataSet(__DIR__.'/../Resolver/Fixtures/route-enhancer-records.csv');
        $this->writeRouteEnhancerSite();

        $today = new DateTimeImmutable('today');
        $stub = new StubMetricProvider([
            new UrlMetric('https://example.com/news/my-article', $today, 'stub.hits', 7),
        ]);

        $this->runImport([$stub]);

        $record = $this->get(RecordDailyMetricsRepository::class)->dailySeries(
            new RecordReference('tx_typo3pagemetrics_manual_annotation', 1),
            0,
            'stub.hits',
            new DateRange($today, $today),
        );

        $page = $this->dailyMetricsRepository->dailySeries(3, 0, 'stub.hits', new DateRange($today, $today));
        self::assertSame(7, $page[$today->format('Y-m-d')] ?? null, 'the page did not get the hit either, so resolution failed rather than the record write');
        self::assertSame(7, $record[$today->format('Y-m-d')] ?? null);
    }

    /**
     * A site whose news page routes its articles, so a detail URL resolves to
     * the page and to the record behind it. Mirrors the fixture the resolver
     * tests use rather than inventing a second shape.
     */
    private function writeRouteEnhancerSite(): void
    {
        $this->get(SiteWriter::class)->write('main', [
            'rootPageId' => 1,
            'base' => 'https://example.com/',
            'languages' => [
                0 => ['title' => 'English', 'enabled' => true, 'languageId' => 0, 'base' => '/', 'locale' => 'en_US.UTF-8', 'navigationTitle' => 'English', 'flag' => 'us'],
            ],
            'errorHandling' => [],
            'routes' => [],
            // Carried over from setUp's own configuration: overwriting the
            // site without it would leave the provider unconfigured and the
            // whole site skipped, which fails as "nothing was imported"
            // rather than as "the enhancer did not match".
            'pageMetrics' => ['enabled' => true, 'retentionDays' => 5],
            'routeEnhancers' => [
                'Articles' => [
                    'type' => 'Simple',
                    'limitToPages' => [3],
                    'routePath' => '/{article}',
                    'aspects' => [
                        'article' => [
                            'type' => 'PersistedAliasMapper',
                            'tableName' => 'tx_typo3pagemetrics_manual_annotation',
                            'routeFieldName' => 'text',
                        ],
                    ],
                ],
            ],
        ]);
    }

    private function countBotAgentRows(): int
    {
        return (int) $this->get(ConnectionPool::class)
            ->getQueryBuilderForTable('tx_typo3pagemetrics_bot_agent_daily')
            ->count('uid')
            ->from('tx_typo3pagemetrics_bot_agent_daily')
            ->executeQuery()
            ->fetchOne();
    }

    private function writeSecondSite(int $retentionDays = 5): void
    {
        $this->get(SiteWriter::class)->write('other', [
            'rootPageId' => 10,
            'base' => 'https://other.example.com/',
            'languages' => [
                0 => ['title' => 'English', 'enabled' => true, 'languageId' => 0, 'base' => '/', 'locale' => 'en_US.UTF-8', 'navigationTitle' => 'English', 'flag' => 'us'],
            ],
            'errorHandling' => [],
            'routes' => [],
            'pageMetrics' => ['enabled' => true, 'retentionDays' => $retentionDays],
        ]);
    }

    private function writeDisabledSite(): void
    {
        $this->get(SiteWriter::class)->write('disabled', [
            'rootPageId' => 10,
            'base' => 'https://disabled.example.com/',
            'languages' => [
                0 => ['title' => 'English', 'enabled' => true, 'languageId' => 0, 'base' => '/', 'locale' => 'en_US.UTF-8', 'navigationTitle' => 'English', 'flag' => 'us'],
            ],
            'errorHandling' => [],
            'routes' => [],
            'pageMetrics' => ['enabled' => false],
        ]);
    }

    /**
     * @return list<DateTimeImmutable>
     */
    private function daysAgo(int ...$days): array
    {
        return array_values(array_map(static fn (int $daysAgo): DateTimeImmutable => new DateTimeImmutable(sprintf('-%d days today', $daysAgo)), $days));
    }

    private function countDailyRows(): int
    {
        return (int) $this->get(ConnectionPool::class)
            ->getQueryBuilderForTable('tx_typo3pagemetrics_daily')
            ->count('uid')
            ->from('tx_typo3pagemetrics_daily')
            ->executeQuery()
            ->fetchOne();
    }

    /**
     * @param list<MetricProviderInterface>     $providers
     * @param list<AnnotationProviderInterface> $annotationProviders
     */
    private function runImport(array $providers, bool $force = false, array $annotationProviders = [], ?DailyMetricsRepository $dailyMetricsRepository = null): int
    {
        $command = new ImportCommand(
            $this->get(SiteFinder::class),
            $this->get(SiteConfigurationReader::class),
            $this->get(Resolver::class),
            $dailyMetricsRepository ?? $this->dailyMetricsRepository,
            $this->unresolvedUrlRepository,
            $this->importStateRepository,
            $this->annotationRepository,
            $this->get(RecordDailyMetricsRepository::class),
            $this->get(BotAgentDetailCollector::class),
            $this->get(ConnectionPool::class),
            $this->get(RetentionPruner::class),
            $providers,
            $annotationProviders,
        );

        $tester = new CommandTester($command);
        $tester->execute($force ? ['--force' => true] : []);

        return $tester->getStatusCode();
    }
}
