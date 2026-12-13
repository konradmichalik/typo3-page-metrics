[Docs](../README.md) › [Background](../background.md) › Metrics and widgets

# Metrics and widgets

How tiles, comparisons, markers and dashboard widgets turn the imported facts into what an editor sees.

## Why machine traffic gets one tile

A provider's `MetricGroup::Machine` metrics fold into one summary tile, and that is not a display preference. A row of equally weighted tiles asserts that its numbers answer the same question, and "how many people read this" and "how often did a crawler fetch it" do not. How a provider declares the group: [Audience and machine metrics](../extending/tiles.md#audience-and-machine-metrics).

## Record attribution

A detail URL such as `/news/my-article` is not a page slug. It is the page `/news` plus a route enhancer, and TYPO3's own router is what turns it back into "page 3, showing news article 42". The import asks the router, so a site that routes records already carries everything the attribution needs, with no extension-specific code and no extra configuration.

The record's table comes from the enhancer's aspect because a persisted mapper cannot work without naming it. The integrator keeps `tableName` correct anyway, since routing itself depends on it.

Ambiguous cases are refused rather than guessed: a wrong record attribution would be worse than none, because nothing downstream could tell. The traffic then still counts for the page that renders it, which is what happened before record attribution existed.

The stored uid is always the default-language one. A persisted mapper returns the translation parent for a translated record, exactly as page resolution returns the default-language page uid for a translated page, so "the record" means the same thing in every language.

Record facts live in `tx_typo3pagemetrics_record_daily`, a sibling of `tx_typo3pagemetrics_daily` rather than an extension of it, so the page module's read path is untouched and carries no empty column. The same hit is counted in both tables on purpose: the page tile means "this page and what it renders below it", the record tile means "this record". Which cases are refused: [Records below a page](../extending/providers.md#records-below-a-page).

## Typical page comparison

The "Typical page" line in a tile's popover is the median across every page of the same site, plus, for count metrics, a rough percentile band. Rate metrics get the median but no band, because "top fifth" would flip meaning between a page-views tile and a bounce-rate tile. Pages or periods with no data are left out; the comparison needs at least two pages to appear and five to name a band.

The AI chatbots and AI crawlers tiles are never benchmarked against the rest of the site: being crawled more is not an achievement.

## Before and after a marker

For a page-scoped marker, the day panel compares the 14 days before it against the 14 days after, metric by metric. Rates are left out because they already divide the change away. The marker's own day counts for neither side, and site-wide markers get no comparison.

## Where dashboard widgets read from

Every widget except What changed and the two homepage widgets (Page metrics, Page metrics breakdown) reads from the same `SiteMetricsOverviewBuilder`, aggregated across all pages of a site rather than a single one. That includes annotations: a dashboard covers the whole site, so it shows every marker regardless of the page one may be scoped to (see [Add a marker](../usage/page-tiles.md#add-a-marker)).

## How What changed picks its sentences

The widget states movements as sentences rather than figures, because the unit an editor acts on is a sentence.

A site's primary metric is the first metric it counts: the one its providers declare earliest that counts things rather than measuring a rate, and that is not machine traffic. Every surface names the same one, so two pages of a site are never charted against different metrics.

All sites' cards go into one ranked list cut to four, because four cards spread over six sites is not four cards. Ranking a whole site's views against one page's percentage points needs a number that means the same in both: how many times over its own [significance threshold](#what-counts-as-a-movement) a movement went, a bare multiple in every unit.

A site's own movement is always listed before any of its pages'. A page that rose 46% inside a site that rose 40% rose with the site, and a reader cannot tell that apart from a page that rose on its own until the site's line has been read.

An empty widget is a finding, not a fault: a widget that always finds something to say is one nobody believes. It is deliberately harder to make this widget speak than the others, so a site produces no cards unless both the whole previous period and the current period up to yesterday were imported. The other surfaces show a number and withhold a badge; this one states a conclusion, and a scheduler that stopped a week ago would otherwise have it publish a fall that never happened.

Machine traffic is left out entirely. How often a crawler fetched a page is a true sentence and not one anybody opened a dashboard to read.

## Movement, not direction

The trend widget ranks by whether a page improved or declined, not by whether its number went up or down. The two only coincide for a metric where higher is better: a rising bounce rate is a decline, and a page whose bounce rate fell shows a green down arrow. Which way round a metric reads is set by its provider, see [Polarity](../extending/tiles.md#polarity).

A metric with no polarity of its own, such as an average time on page, has no improvement to rank by, so the setting falls back to its literal direction.

The widget's icon follows the same reading: it rises for a set of improvements and falls for a set of declines, whichever way the numbers went. On a `LowerIsBetter` metric it therefore points the opposite way to the row arrows, which carry the literal direction. Where the rows disagree, or the metric has no better or worse, the icon drops back to a neutral shape.

## What counts as a movement

A page going from 2 views to 4 has risen by 100%, and ranking on the percentage alone puts it above a page that lost a thousand. On any site with a long tail, that inverts the answer a "what moved" widget exists to give.

So a movement has to clear two thresholds, the pairing Matomo's Generated Insights plugin uses: a share of the previous period's value **and** a floor in the metric's own unit.

| Movement | Share | Floor | Reported |
| --- | --- | --- | --- |
| 2 views to 4 | cleared | not cleared | no |
| 4,000 views to 3,960 | not cleared | cleared | no |
| 20 views to 60 | cleared | cleared | yes, a small page that genuinely tripled is news |

The floor is views for a count and percentage points for a rate: a bounce rate moving from 30% to 33% moved by 3, not by 10.

What survives is ordered by how far it moved, weighted by the traffic behind it, never by the percentage. For a rate the traffic behind it is the denominator: a bounce rate that swung forty points on five entries ranks below one that swung ten on two thousand.

Each provider sets these for its own metrics (see [Significance](../extending/tiles.md#significance)); a metric that names none gets a tenth with no floor. The built-in figures are half of Matomo's, since a TYPO3 site is usually smaller than the Matomo Cloud volumes those were calibrated on. They may still be wrong for a particular installation.

An empty widget is therefore a real answer: nothing moved far enough this period.

## Reading the chart

Each chart scales to its own data, so the shape of the curve says nothing about how big the numbers are. The preset makes that concrete with two compact charts side by side: without a scale, a few dozen visits and a few thousand draw the same picture.

The chart scales to the range its data occupies rather than from zero, and names the first and last day underneath. It shows the shape of the period; the figures are in the tiles and the popover.

The bounds come from the 5th and 95th percentile rather than the extremes, so one freak day cannot flatten every ordinary one into a sliver. A day outside that band is drawn clamped to the edge it exceeds, which understates that one day. Its figure is in the popover's peak and in the chart's spoken summary.

## Collapsed markers

With automatic markers on, an active editorial team produces a `content` marker per edited page per day. Ten pages touched on a Tuesday would be ten ticks on the chart and ten rows in the annotations widget, all saying the same thing, so dashboard widgets collapse them per day and kind.

Authored site-wide markers such as a release or a campaign are never collapsed: counting those would lose what they were written to say. The page module does not collapse either, because there a marker belongs to the page in front of you, and one marker a day on that page is the signal it was derived for.

## The goal column in Most viewed pages

The busiest page is not necessarily the one that earns anything. The goal column puts conversions beside traffic, so a page with a tenth of the traffic and ten times the conversion rate shows as the more interesting row.

The ranking stays on traffic. Ranking by conversions answers a different question than "most viewed" asks, and a widget whose title says one thing while its order says another is worse than two widgets.

A page that converted nothing shows a zero, not an empty cell. The import writes no row for a page with no conversions (see [Goals](../configuration/matomo.md#goals)), so a missing row is how "it did not happen" is stored, the same zero the page's goal tile shows. An empty cell would claim that nobody measured.

The column carries no percentage against the previous period: it states one period's conversions beside one period's traffic, so it never has to withhold a comparison for a period the import did not cover, the way the traffic column does.
