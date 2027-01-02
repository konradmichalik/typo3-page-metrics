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

namespace KonradMichalik\Typo3PageMetrics\Provider\Ga4;

use DateTimeImmutable;
use KonradMichalik\Typo3PageMetrics\Domain\Enum\{MetricGroup, MetricPolarity, MetricUnit};
use KonradMichalik\Typo3PageMetrics\Domain\ValueObject\{DateRange, MetricDefinition, MetricSignificance, RateMetricDefinition, UrlMetric};
use KonradMichalik\Typo3PageMetrics\Provider\SiteAwareMetricProviderInterface;
use TYPO3\CMS\Core\Site\Entity\Site;

use function count;
use function is_array;
use function is_int;
use function is_string;
use function str_starts_with;

/**
 * Ga4MetricProvider.
 *
 * Asks the GA4 Data API for the whole requested range in one report rather
 * than one report per day like MatomoMetricProvider: GA4 charges quota per
 * API call, so a per-day loop would be wasteful/rate-limit-risky over a
 * large retention window. A report too large for one response is paged, and
 * each page's rows are handed on before the next page is asked for, so what
 * a report costs in memory is one page and not the whole retention window.
 * Three reports are needed. Bounce rate is scoped to the
 * landing page (session start), a different dimension than the
 * page-views/sessions report's pagePath, and the channel split needs a
 * session-scoped dimension that would otherwise resplit every metric in the
 * page report (see Ga4ChannelMetrics).
 *
 * "Avg. time on page" and "bounce rate" are GA4 approximations, not the
 * same definitions Matomo uses - see the descriptions on their
 * RateMetricDefinitions.
 *
 * A fourth report joins them where the site configured goals, and only then
 * (see Ga4KeyEventMetrics).
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class Ga4MetricProvider implements SiteAwareMetricProviderInterface
{
    private const string IDENTIFIER = 'ga4';

    /**
     * Below this many views a movement is arithmetic, not news: a page going
     * from two views to four has doubled and means nothing. Paired with the
     * relative threshold, so a small page that genuinely doubled still has to
     * clear both. Deliberately half of what Matomo's Generated Insights uses,
     * because a TYPO3 site is usually smaller than the Matomo Cloud volumes
     * that figure was calibrated on.
     */
    private const int MOVEMENT_FLOOR_VIEWS = 10;

    /**
     * Rows per runReport response. GA4's own default, and well under the
     * 250000 the API allows, because the page is what peak memory costs:
     * a decoded GA4 row is around 2.7 KB of PHP arrays, so a full page is
     * tens of megabytes and a larger one would be hundreds. The channel
     * report of a large site runs to a multiple of that page count, and a
     * request is cheap next to an import that dies before it commits a day.
     */
    private const int REPORT_PAGE_SIZE = 10000;

    public function __construct(
        private Ga4ConfigurationResolver $configurationResolver,
        private Ga4ApiClient $apiClient,
        private Ga4KeyEventMetrics $keyEventMetrics,
        private Ga4ChannelMetrics $channelMetrics,
    ) {}

    public function getIdentifier(): string
    {
        return self::IDENTIFIER;
    }

    public function supports(Site $site): bool
    {
        return null !== $this->configurationResolver->resolve($site);
    }

    public function getMetricDefinitions(): array
    {
        return [
            new MetricDefinition('ga4.pageviews', 'Page views', 'GA4 screenPageViews for this page in the selected period.', 'tabler-eye-search', MetricUnit::Count, 10, '#0969da', MetricPolarity::HigherIsBetter, MetricGroup::Audience, new MetricSignificance(0.1, self::MOVEMENT_FLOOR_VIEWS)),
            new MetricDefinition('ga4.sessions', 'Sessions', 'GA4 sessions that included this page in the selected period.', 'tabler-chart-dots', MetricUnit::Count, 20, '#8250df', MetricPolarity::HigherIsBetter, MetricGroup::Audience, new MetricSignificance(0.1, self::MOVEMENT_FLOOR_VIEWS)),
        ];
    }

    public function getSiteMetricDefinitions(Site $site): array
    {
        return $this->keyEventMetrics->definitionsFor($site);
    }

    public function getRateMetricDefinitions(): array
    {
        return [
            new RateMetricDefinition(
                'ga4.avg_time_on_page',
                'Avg. time on page',
                'Approximation from GA4: total user engagement time (GA4 userEngagementDuration) on this page divided by sessions. Not the same definition as Matomo\'s avg. time on page.',
                'tabler-clock',
                MetricUnit::Seconds,
                30,
                '#bf8700',
                'ga4.engagement_time_seconds',
                'ga4.sessions',
                // See MatomoMetricProvider: neither direction is an
                // improvement without knowing what the page is for.
                MetricPolarity::Neutral,
            ),
            new RateMetricDefinition(
                'ga4.bounce_rate',
                'Bounce rate',
                'Approximation from GA4: engagement-based bounce rate (GA4 bounceRate, landingPage-scoped) for sessions that landed on this page. Not the same definition as Matomo\'s bounce rate.',
                'tabler-door-exit',
                MetricUnit::Percent,
                40,
                '#cf222e',
                'ga4.landing_bounces',
                'ga4.landing_sessions',
                MetricPolarity::LowerIsBetter,
                // Percentage points, not percent: a bounce rate moving from
                // 30% to 33% moved by 3, and under that it is the sort of
                // wobble a handful of visits produces on its own. The figure
                // Matomo's Generated Insights uses for the same metric.
                new MetricSignificance(0.1, 3),
            ),
        ];
    }

    public function getExternalLink(Site $site, string $pageUrl, DateRange $range): ?string
    {
        // GA4's Analytics UI has no stable, documented URL scheme for a
        // pre-filtered single-page report the way Matomo does - a broken
        // or unstable link would be worse than none.
        return null;
    }

    public function fetch(Site $site, DateRange $range): iterable
    {
        $configuration = $this->configurationResolver->resolve($site);

        if (null === $configuration) {
            return;
        }

        $base = $site->getBase();
        $baseUrl = $base->getScheme().'://'.$base->getAuthority();
        $dateRange = ['startDate' => $range->from->format('Y-m-d'), 'endDate' => $range->until->format('Y-m-d')];

        $pageRows = $this->runReportAllPages($configuration, [
            'dateRanges' => [$dateRange],
            'dimensions' => [['name' => 'date'], ['name' => 'pagePath']],
            'metrics' => [['name' => 'screenPageViews'], ['name' => 'sessions'], ['name' => 'userEngagementDuration']],
        ]);

        foreach ($this->rows($pageRows) as [$day, $path, $values]) {
            $url = $baseUrl.$path;
            yield new UrlMetric($url, $day, 'ga4.pageviews', (int) round((float) $values[0]));
            yield new UrlMetric($url, $day, 'ga4.sessions', (int) round((float) $values[1]));
            yield new UrlMetric($url, $day, 'ga4.engagement_time_seconds', (int) round((float) $values[2]));
        }

        $landingRows = $this->runReportAllPages($configuration, [
            'dateRanges' => [$dateRange],
            'dimensions' => [['name' => 'date'], ['name' => 'landingPage']],
            'metrics' => [['name' => 'sessions'], ['name' => 'bounceRate']],
        ]);

        foreach ($this->rows($landingRows) as [$day, $path, $values]) {
            $url = $baseUrl.$path;
            $sessions = (int) round((float) $values[0]);
            $bounceRate = (float) $values[1];
            yield new UrlMetric($url, $day, 'ga4.landing_sessions', $sessions);
            // GA4's Data API returns bounceRate as a pre-computed ratio, not
            // a raw count - derive a plain summable integer from it here so
            // it behaves like every other raw rate component.
            yield new UrlMetric($url, $day, 'ga4.landing_bounces', (int) round($sessions * $bounceRate));
        }

        // Where the sessions above came from, as dimensions on the very
        // metric just yielded without one. The two never mix: the importer
        // keys its aggregate by dimension, so a channel row lands beside the
        // headline rather than in it, and the headline stays the total it
        // was before this existed.
        yield from $this->channelMetrics->metricsFor($baseUrl, $this->runReportAllPages($configuration, $this->channelMetrics->reportBody($dateRange)));

        $keyEventBody = $this->keyEventMetrics->reportBody($site, $dateRange);

        if (null !== $keyEventBody) {
            yield from $this->keyEventMetrics->metricsFor($site, $baseUrl, $this->runReportAllPages($configuration, $keyEventBody));
        }
    }

    /**
     * Loops runReport() until all rows for the request have been fetched,
     * handing each page's rows on before asking for the next one.
     *
     * GA4's Data API caps a single runReport response at the requested
     * 'limit' and reports the true total in the response's 'rowCount'
     * field, a sibling key to 'rows'. A missing/non-numeric 'rowCount' is
     * treated as "no more pages", matching the same defensive assumption
     * used for the rest of this API's response shape in this file.
     *
     * Paging belongs to this method rather than to the report bodies, so
     * 'limit' is set here alongside 'offset': there is one page size for
     * every report instead of three copies of it that can drift apart.
     *
     * @param array<string, mixed> $body
     *
     * @return iterable<array<string, mixed>>
     */
    private function runReportAllPages(Ga4Configuration $configuration, array $body): iterable
    {
        $body['limit'] = self::REPORT_PAGE_SIZE;
        $offset = 0;

        while (true) {
            $body['offset'] = $offset;
            $report = $this->apiClient->runReport($configuration, $body);
            $rows = $report['rows'] ?? [];
            $rows = is_array($rows) ? $rows : [];
            $rowCount = $report['rowCount'] ?? null;
            $fetched = count($rows);
            $offset += $fetched;
            unset($report);

            foreach ($rows as $row) {
                if (is_array($row)) {
                    yield $row;
                }
            }

            // Dropped before the next request is sent and not after it, so
            // the decoded response of two pages is never alive at once.
            unset($rows);

            if (!is_int($rowCount) || $offset >= $rowCount || 0 === $fetched) {
                return;
            }
        }
    }

    /**
     * @param iterable<array<string, mixed>> $rows
     *
     * @return iterable<array{0: DateTimeImmutable, 1: string, 2: list<string>}>
     */
    private function rows(iterable $rows): iterable
    {
        foreach ($rows as $row) {
            $parsedRow = $this->parseRow($row);

            if (null !== $parsedRow) {
                yield $parsedRow;
            }
        }
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array{0: DateTimeImmutable, 1: string, 2: list<string>}|null
     */
    private function parseRow(array $row): ?array
    {
        $dimensionValues = $row['dimensionValues'] ?? [];
        $metricValues = $row['metricValues'] ?? [];

        if (!is_array($dimensionValues) || !is_array($metricValues)) {
            return null;
        }

        $dateValue = $dimensionValues[0]['value'] ?? null;
        $pathValue = $dimensionValues[1]['value'] ?? null;

        if (!is_string($dateValue) || !is_string($pathValue) || '' === $pathValue || !str_starts_with($pathValue, '/')) {
            return null;
        }

        $day = DateTimeImmutable::createFromFormat('Ymd', $dateValue);

        if (false === $day) {
            return null;
        }

        return [$day->setTime(0, 0), $pathValue, $this->extractMetricValues($metricValues)];
    }

    /**
     * @param array<mixed> $metricValues
     *
     * @return list<string>
     */
    private function extractMetricValues(array $metricValues): array
    {
        $values = [];

        foreach ($metricValues as $metricValue) {
            $values[] = is_array($metricValue) && is_string($metricValue['value'] ?? null) ? $metricValue['value'] : '0';
        }

        return $values;
    }
}
