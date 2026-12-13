[Docs](../README.md) › [Background](../background.md) › Providers

# Providers

How the Matomo, GA4 and access log providers fetch their data, what that costs, and what each can measure.

## Matomo goals and channels in few requests

Goal conversions ride along in the `Actions.getPageUrls` call the importer already makes: it adds `idGoal=0` (Matomo's "all goals") and `filter_update_columns_when_show_all_goals=1`. Conversions therefore cost no extra request, and a site with no goals sends exactly the request it always sent.

The obvious way to split visits by channel, `Referrers.getReferrerType` with `segment=pageUrl==<url>`, costs one request per page per day. The importer turns the segment around and asks `Actions.getPageUrls` with `segment=referrerType==<type>`, which returns the same figures transposed at one request per channel, and sends those five as a single `API.getBulkRequest`. The split costs one extra HTTP request per day, whatever the size of the site.

Each channel travels in its own sub-request. A Matomo without the Referrers plugin, or a token not allowed to use segments, fails only that sub-request: page views and visits arrive as always and the tile carries no breakdown. See [Matomo traffic channels](../configuration/matomo.md#traffic-channels).

## GA4 reports and paging

Every report asks for the whole retention window at once, because `date` is one of its dimensions. The Data API answers in pages of 10000 rows; the import reads a page, hands its rows to the importer, and only then asks for the next one. A small property is one request per report, a large one as many requests as its row count needs.

This keeps memory flat regardless of the retention window. The channel report is the largest, one row per channel per page per day against the page report's one row per page per day, and holding it whole was enough to end a first import of a large property in an out-of-memory error. That error is not catchable, so the import died before committing a single day, and the next run started in the same place and died again.

Key events cannot ride along in the page report. Splitting a key event by name needs the `eventName` dimension, and adding it to the existing report would split every page-view row by event name too. So a site with key events sends one additional report per import, filtered server-side to the configured names. See [GA4 key events](../configuration/ga4.md#key-events).

## GA4 channel scope

The channel split is one additional report per import, covering the whole range at once like the two reports already sent. It is scoped to `pagePath`, not to `landingPage`: the split hangs under the sessions tile, which counts sessions that included the page, and a landing-page-scoped split would list parts that do not belong to the whole above them. It also keeps the two providers comparable, since Matomo's page segment is likewise about visits that touched the page.

## How the access log is read

The import emits each day as soon as the reader has moved a full day past it, rather than aggregating the whole window first, so it holds about two days of data regardless of [`retentionDays`](../configuration.md#retentiondays). The one day of slack absorbs a log whose lines straddle midnight, or a rotated file ending shortly into the next day.

Files are read in order of their first entry, not by modification time or file name: backups and `rsync` without `-t` rewrite mtimes to the same instant, and rotation naming schemes (`access.log.1` and `access.log-20261001.gz`) do not sort consistently. If a log set revisits a day already written, the import stops with an error naming the day, deliberately: page views and the visit set for that day would otherwise be double-counted or overwritten.

Every matching file is still read in full; nothing tracks rotation progress across runs. Lines are date-checked before parsing with a substring comparison rather than a regex or date object, which is far cheaper:

| Measurement (1.44M lines, 120 days, 119 gzipped files plus one live plain one) | Time |
| --- | --- |
| Reading and date-checking every line | 1.7 s |
| Parsing every line | 6.4 s |
| Full re-read | 2.35 s, of which 2.33 s is decompression |

An old archive therefore costs mostly in gzip, not in line scanning.

Bot agent detail follows the same per-day boundary: rows are written and dropped as each day finishes. At 400 days, 500 URLs and 10 distinct crawlers this keeps peak memory at 13 MB, against 1945 MB for holding the full run. A run that dies partway keeps agent detail for finished days only. Metric rows are committed per finished day as well, so a run that dies partway keeps metric rows and agent detail for the finished days and loses only the day in progress. A provider that does not emit its days in order commits its metric rows only after the full range is read, so it can leave agent detail without metric rows; the next successful run fills them, and agent rows are a diagnostic drill-down, not something summed elsewhere.

## What the access log can and cannot measure

Only the combined log format (the shared default of Apache and Nginx) is understood, not a custom `LogFormat` or `log_format`. A log line carries no session or client-side signal, so the provider offers only:

| Metric | Counts | Caveat |
| --- | --- | --- |
| Page views | Successful (2xx) and not-modified (304) `GET` requests | A 304 still counts, it only needed no fresh body. Other 3xx responses are excluded, since the eventual 200 on the redirect target is what should count |
| Visits | Distinct (IP, user agent) pairs per day | An approximation, not a true session count. Shared IPs (NAT, proxies) undercount it; bots that slip past the filter overcount it |

"Avg. time on page" and "bounce rate" are not offered: both need a client-side or session signal a raw log does not have.

Requests to `/typo3/` and `/typo3conf/`, and common static asset extensions (`.css`, `.js`, `.png`, `.woff2`, ...), are filtered before counting. Known crawler and bot user agents (search engines, SEO tools, generic HTTP clients like `curl` or `python-requests`) are filtered too, through a fixed, non-configurable signature list: a best-effort filter, not an exhaustive one. See [Access log provider](../configuration/accesslog.md).

## How bot traffic is counted

Bot buckets are counted differently from `accesslog.pageviews` on purpose. A bot hit counts regardless of HTTP status or method, since a bot hitting a dead link or a backend probe is exactly the traffic these metrics exist to surface.

A similar but not identical static-asset exclusion still applies: page views also exclude `.pdf`, `.xml`, `.json` and `.txt`, the bot filter does not. So `/robots.txt` can be bucketed as bot traffic although it is excluded from page views. See [Bot traffic metrics](../configuration/accesslog.md#bot-traffic-metrics).
