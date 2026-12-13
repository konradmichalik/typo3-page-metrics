[Docs](../README.md) › [Usage](../usage.md) › Dashboard widgets

# Dashboard widgets

See page-level metrics site-wide on the TYPO3 dashboard, without opening the page module.

![A dashboard created from the Page Metrics preset](../images/dashboard-widgets.png)

## Set up the dashboard

1. Install [EXT:dashboard](https://docs.typo3.org/permanent/typo3/cms-dashboard/main/en-us/). Without it none of the widgets load (see `Configuration/Services.php`).
1. In the **Dashboard** module, create a new dashboard.
1. Pick the **Page Metrics** preset in the creation wizard.

The new dashboard covers every site the user may see, with the widgets in this order:

1. What changed
1. Page metrics (homepage tiles) and the large Page metrics chart
1. Two compact charts: Visits and Bounce rate
1. Page metrics breakdown of the homepage's Bot traffic (a site without that metric shows its primary metric instead)
1. Two trend widgets: Biggest improvements and Biggest declines
1. Most viewed pages, then Not found pages
1. Page metrics annotations

The compact chart and trend widgets appear more than once with different settings pre-configured, see [Configuration/Backend/DashboardPresets.php](../../Configuration/Backend/DashboardPresets.php).

## Add a single widget

1. On a dashboard, add a widget and open the **Page Metrics** group.
1. Pick a widget from the [catalog](#widget-catalog).
1. On TYPO3 14, open the widget's settings to set the options in the *Configurable* column.

Each widget lists every site that has a configured metric provider and whose root page the backend user may show (see [Access](../configuration/access.md#dashboard-widgets)), and skips other sites entirely.

### Widget catalog

| Widget | Identifier | Shows | Fixed period | Configurable |
| --- | --- | --- | --- | --- |
| What changed | `pageMetricsInsight` | Up to four sentences on the significant movements across the sites the user may see, and nothing when nothing moved significantly | 30 days | none |
| Page metrics | `pageMetrics` | Each site's homepage tiles: page views, visits, avg. time on page, bounce rate | none | Period (7/30/90 days) |
| Page metrics breakdown | `pageMetricsBreakdown` | One configured metric of each site's homepage (defaults to the site's primary metric): its curve, its last day/previous day/peak/average/via redirects figures, and its breakdown into parts where it has one (e.g. Bot traffic split by crawler), drawn as a donut where every part can be sized | none | Metric, period (7/30/90 days) |
| Page metrics chart | `pageMetricsChart` | A daily chart of one metric per site, with annotation markers | none | Metric, period (7/30/90 days), marker category |
| Page metrics chart (compact) | `pageMetricsChartCompact` | The same chart, sized for compact dashboard layouts | none | Metric, period (7/30/90 days), marker category |
| Most viewed pages | `pageMetricsTopPages` | The highest-traffic pages per site, linked into the page module | 30 days | Page level, include subpages, goal column |
| Page metrics trend | `pageMetricsTrend` | Pages that improved or declined most against the previous period | 7/30/90 days | Metric, movement (declines/improvements), period |
| Not found pages | `pageMetricsNotFoundPages` | URLs the daily import could not resolve to a page, with the reason. A record detail URL served by a route enhancer resolves to the page that renders it and does not appear here; one below the same page that no record matches still does | 30 days | none |
| Page metrics annotations | `pageMetricsAnnotations` | Recent annotations with their kind and, for one that ran for a while, its last day | 90 days | none |

> [!NOTE]
> Every widget with an entry in the *Configurable* column needs TYPO3 14. Its settings dialog relies on `WidgetRendererInterface`, which TYPO3 13.4's EXT:dashboard does not have. On TYPO3 13.4 only *What changed*, *Not found pages* and *Page metrics annotations* are registered, and a dashboard preset skips the rest.

All widgets except What changed and the two homepage widgets aggregate across all pages of a site, annotations included: a dashboard shows every marker regardless of its [page scope](page-tiles.md#add-a-marker). See [Where dashboard widgets read from](../background/metrics.md#where-dashboard-widgets-read-from).

## Read what changed

1. Add the **What changed** widget, or open a dashboard created from the preset, where it comes first.
1. Read its sentences, for example:

    ```text
    Page views, 30 days: 1,655, up 29% against the previous period.
    Biggest riser by page views: "Services", up 46% to 2,610.
    ```

Each site fills four slots: its own movement on its primary metric, its most significant other metric, the page that rose most and the page that fell most. All sites' cards are ranked in one list cut to four, a site's own movement always before its pages', and each card names its site when the dashboard covers more than one.

| Widget state | Meaning |
| --- | --- |
| No sentences | Nothing moved significantly. This is a finding, not a fault |
| No cards for a site | The whole previous period or the current period up to yesterday is not fully imported |
| A site says it has no provider | No metric provider is configured, so nothing was collected |

A site's **primary metric** is the earliest metric its providers declare that counts things rather than measuring a rate and is not machine traffic. A site that declares only rates has no primary metric, and the surfaces that need one treat it like a site with no provider. Machine traffic is left out of this widget entirely. Why it ranks and withholds this way: [How What changed picks its sentences](../background/metrics.md#how-what-changed-picks-its-sentences).

## Find pages that lost traffic

1. Add a **Page metrics trend** widget, or use the preset's *Biggest declines*.
1. Set **Movement** to *Biggest declines* (or *Biggest improvements* for the opposite).
1. Pick a **Metric** and a **Period**.

The widget lists the pages that declined most against the previous period. It ranks by improved or declined, not by up or down: a rising bounce rate is a decline, and a page whose bounce rate fell shows a green down arrow. A metric with no polarity, such as an average time on page, falls back to the literal direction. Details: [Movement, not direction](../background/metrics.md#movement-not-direction).

A movement only counts once it clears both a share of the previous value and a floor in the metric's own unit, so an empty widget means nothing moved far enough this period. See [What counts as a movement](../background/metrics.md#what-counts-as-a-movement).

## Chart a metric over time

1. Add a **Page metrics chart** (or its compact variant).
1. Pick a **Metric**. It defaults to each site's primary metric. An explicit choice is only meaningful for a single-site widget: a multi-site widget falls back to each site's own primary metric for any site whose provider does not support the chosen one. The same applies to the trend widget's **Metric**.
1. Optionally set **Marker category** to show one kind of marker only, for example releases against the curve. Left empty, it shows all of them.

The chart draws the period day by day with annotation markers, scaled to its own data rather than from zero, with the first and last day named underneath. A key under the chart names the marker categories actually drawn, not every category that exists. How to read the scale: [Reading the chart](../background/metrics.md#reading-the-chart).

### Collapsed markers

Dashboard widgets collapse markers that cover one page on one day without subpages, most of them [automatic](page-tiles.md#automatic-markers), into a single marker per day and kind that counts the pages and names the first three, `14 pages updated (About, Home, Imprint and 11 more)`. It draws one tick, takes one row in the annotations widget, and its tooltip reads the same sentence.

| Marker | Collapsed |
| --- | --- |
| About exactly one page, on exactly one day | yes |
| Covering a subtree, or running for several days | no |
| Authored site-wide marker, such as a release or campaign | no |

Collapsing works per kind, so it composes with **Marker category**: narrowing to `content` leaves the day's one collapsed content marker, narrowing to `release` leaves release markers untouched. The page module does not collapse. Why: [Collapsed markers](../background/metrics.md#collapsed-markers).

## Rank sections by traffic

1. Add **Most viewed pages**. By default it ranks every individual page across the whole site.
1. Set **Page level** to rank only pages at that depth below the site root (Level 1 = top-level sections, Level 2 = their children, and so on).
1. Enable **Include subpages** to roll each page's subtree into its own number. It only has an effect once a page level is set.

Each row now stands for a whole section, so you see which top-level section performs best as a whole, not just its landing page.

## Compare traffic with conversions

1. In **Most viewed pages**, pick a **Goal column**. It lists the goals declared under `pageMetrics.goals`, by the label the site gave them; see [Goals](../configuration.md#goals).

A second column shows that goal's conversions for the same pages and period. The ranking stays on traffic, a page that converted nothing shows `0`, and the column carries no percentage against the previous period. A site that declared no goals is offered no setting and keeps the widget unchanged; a goal declared by another site is ignored, so the column header is always the label of the site it stands above. Why: [The goal column in Most viewed pages](../background/metrics.md#the-goal-column-in-most-viewed-pages).

## Check how current a widget is

1. Read the date printed underneath a widget that shows imported numbers (tiles, chart, most viewed pages, trend).

It names the day the data is from and is marked as stale once the import is more than two days behind; see [Data age](page-tiles.md#data-age). Each row covers one site, so the date is that site's own provider's, never a compromise between several.
