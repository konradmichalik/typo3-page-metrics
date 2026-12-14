[Docs](../README.md) › [Extending](../extending.md) › Tiles

# Tiles

Contribute a tile of your own to the page module header, and decide how your provider's metrics read as tiles.

## Add a tile with `ModifyMetricTilesEvent`

Listen to `ModifyMetricTilesEvent` when the tile's data does not come from the daily-import pipeline at all, for example a value computed on the fly or read from another extension's own storage. You skip the full `MetricProviderInterface` contract (`getIdentifier()`, `supports()`, `fetch()`, definitions).

```php
<?php

declare(strict_types=1);

namespace Acme\EditorialRating\EventListener;

use KonradMichalik\Typo3PageMetrics\Domain\Enum\{MetricPolarity, MetricUnit, TrendDirection};
use KonradMichalik\Typo3PageMetrics\Domain\ValueObject\MetricTile;
use KonradMichalik\Typo3PageMetrics\Event\ModifyMetricTilesEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;

final class AddEditorialRatingTileEventListener
{
    #[AsEventListener('acme-editorial-rating/add-rating-tile')]
    public function __invoke(ModifyMetricTilesEvent $event): void
    {
        $event->addTile(new MetricTile(
            identifier: 'acme_editorial_rating.rating',
            label: 'Editorial rating',
            description: 'Shown on every page, regardless of the configured metric provider.',
            icon: 'actions-plus',
            color: '#57606a',
            unit: MetricUnit::Count,
            value: 42,
            formattedValue: '42',
            sparkline: [],
            deltaPercent: null,
            trend: TrendDirection::Flat,
            redirectSharePercent: 0,
            externalLink: null,
            previousFormattedValue: '',
            polarity: MetricPolarity::HigherIsBetter,
        ));
    }
}
```

The page module header now shows an "Editorial rating" tile after the provider tiles.

| Member | Purpose |
| --- | --- |
| `getTiles()` | The tiles the built-in providers (Matomo, GA4, access log) already contributed |
| `setTiles(array $tiles)` | Replace the whole list |
| `addTile(MetricTile $tile)` | Append one tile |
| `$site`, `$pageId`, `$languageId` | The page the header is rendered for |
| `$tileRange`, `$previousRange`, `$sparklineRange` | The `DateRange`s the tiles were built for, so your tile can use the same period |

- The event is dispatched once per page-header render, after the built-in `MetricProviderInterface` providers have contributed their tiles.
- Leave the trailing `MetricTile` parameters `previousPeriodCovered`, `previousValue` and `recordFormattedValue` alone. The import pipeline fills them from the coverage window and the dimension rows; a listener's tile brought its own numbers and knows neither, and the defaults say "no claim made".
- A tile from this event names no source in its popover, since it belongs to no provider.
- `polarity` works as described under [Polarity](#polarity).

## Name your provider

A tile's popover names the source its numbers came from, either in the label of the link into your tool or in a marker beside the heading. The name is looked up as `provider.<identifier>` in this extension's `locallang_mod.xlf`; an identifier it does not know is shown as is, so a provider called `plausible` shows "plausible".

Ship a real name by adding the trans-unit through `locallangXMLOverride` in your extension:

```php
$GLOBALS['TYPO3_CONF_VARS']['SYS']['locallangXMLOverride']['EXT:typo3_page_metrics/Resources/Private/Language/locallang_mod.xlf'][]
    = 'EXT:acme_plausible/Resources/Private/Language/page_metrics_overrides.xlf';
```

The popover now names "Plausible" wherever the override file defines `provider.plausible`.

## Polarity

`polarity` says whether a rise in your metric is an improvement, and nothing else can: the platform never interprets what a metric means. It decides the colour of the trend badge and the word a screen reader reads out for it.

| Value | Use for |
| --- | --- |
| `HigherIsBetter` (default) | page views, visits, conversions |
| `LowerIsBetter` | bounce rate, error counts |
| `Neutral` | anything whose direction is not a judgement, such as an average time on page |

- A metric where a rise is the bad outcome needs `MetricPolarity::LowerIsBetter`, or a worsening number shows in green and is announced as improved.
- The arrow icon beside a row always follows the actual direction, so `LowerIsBetter` shows a down arrow in green rather than inverting the arrow. The one icon above a whole trend widget is the exception and points by improvement, see [Movement, not direction](../background/metrics.md#movement-not-direction).
- `MetricDefinition`, `RateMetricDefinition` and `MetricTile` all take it.
- `MetricDefinition::$maxDimensions` was removed in the change that added `polarity`: it was never read. A positional call that passed it now fails loudly instead of silently landing in `polarity`.

## Audience and machine metrics

`group` says who your metric counts: `MetricGroup::Audience` (the default) means people, `MetricGroup::Machine` means everything else, such as crawlers, AI agents, link-preview fetchers and monitoring.

| Group | Display |
| --- | --- |
| `Audience` | One tile each, in the page module and in the dashboard's tiles widget |
| `Machine` | All of a provider's machine metrics fold into one summary tile carrying their total, which lists the parts when opened |

- The fold is per provider, so yours summarises its own metrics and not somebody else's.
- The summary tile sits where your first machine metric's `sortOrder` would have put it, so the order you declared is the order that shows.
- Storage and import do not change: each machine metric keeps its own identifier and its own daily rows. Only the display is folded.
- Only `MetricDefinition` takes it, appended after `polarity`. It is a new trailing parameter, so a positional call written against the older constructor keeps meaning what it meant.
- `RateMetricDefinition` has no `group`: a rate cannot be summed, so there is nothing for a machine-side rate to fold into.

The fold is not a display preference, see [Why machine traffic gets one tile](../background/metrics.md#why-machine-traffic-gets-one-tile).

## Significance

`significance` says how far your metric has to move before the trend widget calls it a movement.

```php
new MetricDefinition(
    'acme.downloads',
    'Downloads',
    'Completed downloads of this page\'s attachment.',
    'tabler-download',
    MetricUnit::Count,
    50,
    '#0969da',
    MetricPolarity::HigherIsBetter,
    MetricGroup::Audience,
    new MetricSignificance(0.1, 10),
);
```

A download count now counts as a movement only when it changed by at least a tenth and by at least ten downloads.

| Argument | Meaning |
| --- | --- |
| `relative` | A share of the previous period's value: `0.1` means "at least a tenth" |
| `absolute` | A floor in your metric's own unit: views for a count, percentage points for a rate, seconds for a duration. `0` switches the floor off |

- It is optional. A metric that omits it gets a tenth of the previous period's value with no floor.
- Both figures have to be cleared, which is the point of having two.
- Pick the floor just above the range where a handful of events is indistinguishable from noise for your metric's actual volumes. It exists to stop a page going from two to four leading a list of what rose.
- The bundled providers use ten views and three percentage points, deliberately half of what Matomo's Generated Insights plugin uses, because a TYPO3 site is usually smaller than the volumes that figure was calibrated on.
- `MetricDefinition` and `RateMetricDefinition` both take it, as their last parameter.
- Ordering within what survives the thresholds is not yours to set: it is the size of the movement weighted by the traffic behind it, which for a rate is the denominator.

See also: [What counts as a movement](../background/metrics.md#what-counts-as-a-movement)
