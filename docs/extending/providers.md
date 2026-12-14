[Docs](../README.md) › [Extending](../extending.md) › Metric providers

# Metric providers

Implement `MetricProviderInterface` to feed the daily import from a source of your own, with its facts stored, kept for the site's retention window and shown in the page module and the dashboard widgets like Matomo's.

For a single tile whose data needs no import, [`ModifyMetricTilesEvent`](tiles.md#add-a-tile-with-modifymetrictilesevent) is enough. The `Matomo`, `Ga4` and `AccessLog` providers under `Classes/Provider/` are full examples.

## Implement `MetricProviderInterface`

| Method | Returns |
| --- | --- |
| `getIdentifier()` | The provider's id, e.g. `plausible` |
| `supports(Site $site)` | Whether this source is configured for that site |
| `getMetricDefinitions()` | `list<MetricDefinition>`: summable metrics, one tile each |
| `getRateMetricDefinitions()` | `list<RateMetricDefinition>`: ratios computed as `sum(numerator) / sum(denominator)` over a period |
| `getExternalLink(Site $site, string $pageUrl, DateRange $range)` | A deep link into your tool, pre-filtered to page and period, or `null` |
| `fetch(Site $site, DateRange $range)` | `iterable<UrlMetric>`: one `(url, date, metric, value, dimension)` fact each |

<details>
<summary>A complete provider for a Plausible-style API, with its service registration</summary>

```php
<?php

declare(strict_types=1);

namespace Acme\PlausibleMetrics\Provider;

use DateTimeImmutable;
use KonradMichalik\Typo3PageMetrics\Domain\Enum\{MetricGroup, MetricPolarity, MetricUnit};
use KonradMichalik\Typo3PageMetrics\Domain\ValueObject\{DateRange, MetricDefinition, MetricSignificance, UrlMetric};
use KonradMichalik\Typo3PageMetrics\Provider\MetricProviderInterface;
use TYPO3\CMS\Core\Site\Entity\Site;

final readonly class PlausibleMetricProvider implements MetricProviderInterface
{
    public function __construct(private PlausibleApiClient $client) {}

    public function getIdentifier(): string
    {
        return 'plausible';
    }

    public function supports(Site $site): bool
    {
        return '' !== ($site->getConfiguration()['plausibleDomain'] ?? '');
    }

    public function getMetricDefinitions(): array
    {
        return [
            new MetricDefinition('plausible.pageviews', 'Page views', 'Page views counted by Plausible.', 'tabler-eye-search', MetricUnit::Count, 10, '#0969da', MetricPolarity::HigherIsBetter, MetricGroup::Audience, new MetricSignificance(0.1, 10)),
        ];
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
        foreach ($this->client->dailyPageviews($site->getConfiguration()['plausibleDomain'], $range->from, $range->until) as $row) {
            yield new UrlMetric($row['url'], new DateTimeImmutable($row['date']), 'plausible.pageviews', $row['pageviews']);
        }
    }
}
```

```yaml
services:
  Acme\PlausibleMetrics\Provider\PlausibleMetricProvider:
    tags:
      - name: page_metrics.metric_provider
```

</details>

Tag the service `page_metrics.metric_provider`; the next [`page-metrics:import`](../reference.md#page-metricsimport) then stores `plausible.pageviews` for every enabled site whose `supports()` returns true.

- The identifier is at most 32 characters, a metric identifier at most 64. Namespace metric identifiers by the provider id (`plausible.pageviews`): they are stored verbatim, so renaming one is a data migration.
- A `UrlMetric` URL must be absolute with an `http` or `https` scheme. The import skips every other fact.
- Values are integers in the metric's own unit. `MetricUnit::Currency` counts minor units: a revenue of 12.50 is `1250`.
- A fact without a dimension is the headline total. The same fact sent again with a `dimension` names a part of it. Derived and diagnostic rows are computed from the headline only.
- `fetch()` gets the range from the day after the last imported one. A first import and `--force` ask for the whole retention window, [`pageMetrics.retentionDays`](../configuration.md#retentiondays).
- `MetricProviderInterface` is `@api`. The optional capabilities below are separate interfaces, so a provider that implements none of them behaves exactly as before.
- How a metric reads as a tile (source name, polarity, group, significance) is described in [Tiles](tiles.md).

## Metrics that depend on the site

Implement `SiteAwareMetricProviderInterface` in addition when some metrics exist only on some sites. A [goal](../usage/page-tiles.md#goal-tiles) is the case: it exists because an operator configured it on one site, with a label and a polarity of that site's choosing, so no static list can describe it.

```php
public function getSiteMetricDefinitions(Site $site): array
{
    return $this->goalMetrics->definitionsFor($site);
}
```

The site's goals now appear after the static metrics.

- What comes back is additional to `getMetricDefinitions()`, never a replacement. The two lists are concatenated.
- The definitions are ordinary `MetricDefinition`s, and the values behind them are ordinary metrics stored by the usual import.
- It is a second interface rather than a `Site` parameter on `getMetricDefinitions()`, because adding a parameter to the `@api` interface would make PHP reject every third-party provider implementing it.

## Importing a long range

Implement `DayOrderedMetricProviderInterface` in addition when `fetch()` yields every fact of a day before any fact of a later day and never returns to a day it has left. It has no methods of its own.

| Aspect | Without | With |
| --- | --- | --- |
| Writing | After the whole range is read | Each day as soon as the provider has moved on |
| Memory on a first import or `--force` | The whole retention window, for a busy site hundreds of megabytes of facts | About one day |
| Provider fails partway | Nothing written | The days before the failure are imported |

- The Matomo and access log providers implement it. GA4 does not: it runs several reports, each starting at the first day again.
- A provider that promises the order and then breaks it stops the import with an exception instead of overwriting a written day with part of its total.

## Records below a page

Traffic on a detail URL such as `/news/my-article` is attributed to the record as well as to the page `/news`, through TYPO3's own router. A provider needs no code and the site no extra configuration: the record's table comes from the route enhancer's aspect.

```yaml
routeEnhancers:
  News:
    type: Extbase
    extension: News
    plugin: Pi1
    routes:
      - { routePath: '/{news_title}', _controller: 'News::detail', _arguments: {news_title: news} }
    aspects:
      news_title:
        type: PersistedAliasMapper
        tableName: tx_news_domain_model_news
        routeFieldName: path_segment
```

Hits on `/news/my-article` now count for the news record behind it and for the page `/news`.

`tableName` is the whole contract. Any mapper that declares one takes part, including a third-party one; a mapper that does not, such as a `StaticRangeMapper` on a pagination segment, maps a number to a number, not to a row.

| Situation | Result |
| --- | --- |
| The route maps two records at once, e.g. `/{category}/{article}` | No record. The URL does not say which one the page is about |
| One argument name claimed by two enhancers for different tables | No record, same reason |
| A mapper that names no table | No record |
| An enhancer whose extension is no longer installed | No record, and the import run continues |

- In each refused case the traffic still counts for the page that renders it.
- The stored uid is always the default-language one; the language stays a dimension of the fact.
- Record facts live in `tx_typo3pagemetrics_record_daily`, keyed on `(date, record_table, record_uid, sys_language_uid, provider, metric, dimension)`. The same hit is counted there and in `tx_typo3pagemetrics_daily` on purpose.

Why it is built this way: [Record attribution](../background/metrics.md#record-attribution).
