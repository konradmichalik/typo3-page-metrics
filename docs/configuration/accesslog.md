[Docs](../README.md) › [Configuration](../configuration.md) › Access log

# Access log provider

Reads the site's own Apache or Nginx access log directly, with no analytics service needed.

```yaml
pageMetrics:
  enabled: true
  providers:
    accesslog:
      pathPattern: '/var/log/nginx/example.com-access.log*'
```

| Setting | Type | Default | Effect |
| --- | --- | --- | --- |
| [`pathPattern`](#pathpattern) | string, required | none | Glob pattern matching the log and its rotations |

It offers page views, visits and bot traffic, but no "avg. time on page" or "bounce rate": both need a client-side or session signal a raw log does not have, so use Matomo or GA4 for those. Only the **combined** log format (the shared default of Apache and Nginx) is understood, not a custom `LogFormat` or `log_format`. What each number counts: [What the access log can and cannot measure](../background/providers.md#what-the-access-log-can-and-cannot-measure).

## `pathPattern`

```yaml
pathPattern: '/var/log/nginx/example.com-access.log*'
```

Passed to PHP's `glob()`, so a rotated set like `access.log`, `access.log.1` and `access.log-20261001.gz` is read as one set. Gzip is detected by content, not file name, so oddly named compressed rotations are still read. Without a non-empty `pathPattern` the provider is not used for the site.

- Point it at one server's rotation set. If the set revisits a day already written, the import stops with an error naming the day, because page views and visits for that day would otherwise be double-counted or overwritten.
- A file that cannot be read is skipped rather than failing the run.
- Every matching file is read in full on every run; nothing tracks rotation progress. An old gzipped archive costs mostly decompression time ([numbers](../background/providers.md#how-the-access-log-is-read)).

## Running it alongside Matomo or GA4

Metric identifiers are namespaced per provider (`matomo.pageviews`, `accesslog.pageviews`), so two providers can be configured on one site without their rows colliding. What that does not avoid is two "Page views" tiles with different numbers. The pairing [`metrics`](../configuration.md#metrics) exists for is Matomo for audience numbers plus the access log for bot traffic, which Matomo cannot see at all since bots do not run its JavaScript:

```yaml
pageMetrics:
  enabled: true
  providers:
    matomo:
      endpoint: 'https://matomo.example.com/'
      siteId: 3
      tokenAuth: '%env(MATOMO_TOKEN)%'
    accesslog:
      pathPattern: '/var/log/nginx/example.com-access.log*'
      metrics:
        - machine
```

Matomo keeps the page views and visits tiles, the access log contributes only its bot buckets. `machine` covers every bucket in [Bot traffic metrics](#bot-traffic-metrics), including ones added in a later release. The access log offers no rate metrics, so the rule that `metrics` does not cover them does not affect it.

## Logs shared by several virtual hosts

Where a `LogFormat` or `log_format` ends in `%v`, each line is only counted for the site whose own host served it; lines for other hosts are skipped. Without this, every site sharing such a log would count every other site's traffic as its own.

A site's own hosts are its `base`, the `base` of each language, and any [`resolution.additionalHosts`](../configuration.md#resolutionadditionalhosts) entries. The comparison ignores case, a port and a leading `www.`, since Apache writes the vhost's canonical `ServerName` into `%v`, which is often the bare domain while a site's `base` names the `www` one.

```yaml
pageMetrics:
  resolution:
    additionalHosts:
      - www.example.com
```

If your log carries `%v` and metrics come out empty, check this first: a `ServerName` of `shop.example.com` against a site `base` of `https://example.com/` matches nothing until `shop.example.com` is listed. The import reports how many facts each run attributed, so a run that matched nothing says so.

A log with no `%v` token counts every line for the site, the common single-vhost case. Lines for another host are dropped rather than recorded as unresolved URLs, since a foreign host that is itself a site here would otherwise resolve onto that site's own pages.

## Bot traffic metrics

Every line `BotTaxonomy` can classify is sorted into one of five buckets and reported as its own per-page, per-day metric. Traffic it cannot name (an unnamed vendor crawler, an empty user agent) falls into neither a bucket nor the human metrics.

| Metric | Counts |
| --- | --- |
| `bot.ai_chatbot` | AI chatbots fetching a page live for a specific user request |
| `bot.ai_crawler` | AI crawlers collecting content for training or an AI search index |
| `bot.search` | Real search-engine indexers |
| `bot.social` | Social platforms generating link previews |
| `bot.tool` | SEO tools, monitoring services and generic HTTP clients |

All five are `machine` metrics, so the page module folds them into one **Bot traffic** tile that breaks down when opened; the two AI buckets also get their own tile, counted in both places. See [Bot traffic](../usage/page-tiles.md#bot-traffic).

A bot hit counts regardless of HTTP status or method, so bot numbers do not add up with `accesslog.pageviews`; `/robots.txt`, for example, is bot traffic but never a page view ([how they differ](../background/providers.md#how-bot-traffic-is-counted)).

Which bot made the hits, and whether its request path looked spoofed, is recorded per site, page, day, bucket and agent in `tx_typo3pagemetrics_bot_agent_daily`, with a `hits_suspicious` column. The two AI buckets show that detail in their tiles, see [AI chatbots and AI crawlers](../usage/page-tiles.md#ai-chatbots-and-ai-crawlers). The other three buckets' agents, and the spoofing count of all five, are only queryable in the database today; a bot-traffic backend module built on them is planned.

To inspect a log file without touching the database, use [`page-metrics:analyze`](../reference.md#page-metricsanalyze).
