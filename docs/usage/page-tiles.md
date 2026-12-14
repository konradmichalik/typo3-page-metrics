[Docs](../README.md) › [Usage](../usage.md) › Page tiles

# Page module tiles

Read a page's traffic, goals and bot visits as tiles in **Web → Page**, and mark the events that explain a change.

![Page metrics tiles below the page title, with the period switch above them](../images/page-tiles.png)

## Read the metrics of a page

1. Open **Web → Page**.
1. Select a page in the page tree.
1. Click or focus a tile.

The tiles appear below the page title, fetched via AJAX after the page module itself has loaded. The tile's popover shows a day-by-day sparkline, the period's key figures (last day, previous day, peak, average, redirect share), a link to the source (e.g. "Open in Matomo") and a "Typical page" comparison: the median across every page of the same site, plus a rough percentile band for count metrics. How that comparison is computed: [Typical page comparison](../background/metrics.md#typical-page-comparison).

![Sparkline popover for the Visits tile, showing last day/previous day/peak/average and a dated tooltip](../images/page-tiles-sparkline-popover.png)

### Goal tiles

A configured Matomo goal or GA4 key event gets its own tile behind the traffic tiles, labelled as the operator named it, with a revenue tile alongside if the goal carries one. A goal's polarity is configurable, since not every goal should read as "more is better", see [`goals`](../configuration.md#goals). Configuration is per provider: [Matomo goals](../configuration/matomo.md#goals), [GA4 key events](../configuration/ga4.md#key-events).

### Bot traffic

When the access-log provider is configured, its five bot buckets fold into one grey **Bot traffic** tile rather than five extra ones. The popover breaks down what each bucket counts; see [bot traffic metrics](../configuration/accesslog.md#bot-traffic-metrics).

### AI chatbots and AI crawlers

| Tile | Counts |
| --- | --- |
| **AI chatbots** | Live per-request fetches |
| **AI crawlers** | Training and index crawls |

These two of the five bot buckets also get their own tile before the Bot traffic tile and count towards it too. Their popovers name the bots behind the number (`GPTBot`, `ClaudeBot`, `ChatGPT-User`, ...) with a short description on hover, drawn from the agent detail the import records. Neither tile is benchmarked against the rest of the site; how a provider marks a metric as audience or machine: [Audience and machine metrics](../extending/tiles.md#audience-and-machine-metrics).

## Switch the period

1. Pick **7**, **30** or **90 days** in the switch above the tiles.

Every tile and its sparkline now cover that period. The choice is carried in the URL, so it survives a reload or a bookmark.

## Include subpages

1. Open the options menu (`⋮`). The **Include subpages** entry is only offered when the page has subpages.
1. Select **Include subpages**.

The tiles now aggregate the whole subtree instead of the current page, useful for a section landing page whose traffic sits on its children.

## See where visitors came from

1. Open the popover of the visits (Matomo) or sessions (GA4) tile.

The number is broken down by traffic channel, always in this order. A channel with no traffic in the period is left out.

| Channel | What lands in it |
| --- | --- |
| `Direct` | No referrer at all: typed, bookmarked, or an app that sends none |
| `Search` | A search engine's own results |
| `Social` | A social network |
| `Referral` | Another website linking here |
| `Campaign` | Traffic carrying campaign tagging |
| `Other` | Traffic the provider could not place |

Both providers map their own vocabulary onto this list. Provider-specific edge cases: [Matomo](../configuration/matomo.md#traffic-channels), [GA4](../configuration/ga4.md#traffic-channels).

## Check how current the numbers are

1. Read the **Data through** date in the toolbar.
1. If it is marked as a warning, check whether the scheduled [`page-metrics:import`](../reference.md#page-metricsimport) still runs.

### Data age

The date is the last day the import treats as complete, usually yesterday, since a scheduled run may only have caught part of today. With more than one provider, the earliest of their days is shown. More than two days behind, the mark turns into a warning.

### Days without data

A sparkline draws a day the extension has no number for as a gap, and a day with no traffic as a zero. That window starts where the provider's own data starts, not where [`retentionDays`](../configuration.md#retentiondays) asked back to, and moves up as older data is deleted by the next import without failures.

## Explain a change with markers

1. Look for markers on a sparkline: a dashed line for a single day, a strip along the bottom for a range.
1. Click a marker.

A day panel opens with every marker that explains that day and what each metric did on it. For a page-scoped marker it also compares the 14 days before against the 14 days after, metric by metric, rates excluded, with the marker's own day on neither side. If either window still has unimported days, the row says so instead of showing a number. Site-wide markers get no comparison ([why](../background/metrics.md#before-and-after-a-marker)).

### Marker sources

Markers appear on every sparkline and in the annotations widget of the [dashboard](dashboard-widgets.md#widget-catalog).

| Source | Where it comes from |
| --- | --- |
| Automatic | Derived by `page-metrics:import` from what TYPO3 already records, see [Automatic markers](#automatic-markers) |
| Imported | A registered `AnnotationProviderInterface`. The bundled Matomo provider imports Matomo's own annotations (e.g. release markers); GA4 has no equivalent API |
| Manual | A "Page metrics annotation" record in the TYPO3 backend. The only option for GA4-only sites or events tied to no external API, see [Add a marker](#add-a-marker) |

### Automatic markers

| Marker | Derived from | Says |
| --- | --- | --- |
| `content` | `sys_history`, for the page record and its content elements | This page changed on this day |
| `seo` | `sys_redirect`, the day a redirect to the page was created | A redirect now leads here |

Multiple edits on one day fold into one marker. Only the last 90 days are derived, workspace edits are ignored, and `seo` markers need EXT:redirects installed. To switch them off, see [Turn off automatic markers](#turn-off-automatic-markers).

### Marker categories

Release, campaign, content change, redesign, incident, SEO change, external event. The category is shown in the marker's icon and tooltip, never by colour. Annotations with no category, including all pre-existing ones, read as "release".

## Add a marker

1. Give the site a page for manual annotations in its site configuration:

    ```yaml
    pageMetrics:
      annotations:
        storagePid: 42
    ```

1. In **Web → Page**, open the options menu (`⋮`) and select **Add marker**. The form is pre-filled with the site, the page and today's date.
1. Pick a [category](#marker-categories).
1. Leave **Last day** empty for a one-day event, drawn as a tick, or set it for a campaign or freeze that ran for a while, drawn as a strip.
1. Leave **Page** empty for a site-wide marker, or pick a page to scope it to that page (and, with **Also applies to subpages**, its subtree).
1. Save the record.

The marker now appears on the sparklines in its scope; dashboard widgets show every marker regardless of page. Creating one needs the "Page metrics annotation" table under **Allowed tables** plus content-edit permission on the storage page, see [Who may create a marker](../configuration/access.md#who-may-create-a-marker). Without `storagePid`, records are still created through **New record** on whichever page you choose.

## Turn off automatic markers

1. Set `automatic: false` in the site configuration:

    ```yaml
    pageMetrics:
      enabled: true
      annotations:
        automatic: false
    ```

From the next run on, `page-metrics:import` derives no `content` or `seo` markers for that site.
