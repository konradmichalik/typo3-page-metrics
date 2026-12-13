# Configuration

Every setting lives in a site's `config/sites/<identifier>/config.yaml`, under the `pageMetrics` key.

```yaml
pageMetrics:
  enabled: true
  providers:
    matomo:
      endpoint: 'https://matomo.example.com/'
      siteId: 3
      tokenAuth: '%env(MATOMO_TOKEN)%'
```

The examples below show only the part under `pageMetrics`. A site without a `pageMetrics` key is not opted in. A malformed value under an existing key stops the site configuration from loading with a message such as `Site "main": "pageMetrics.retentionDays" must be a positive integer.`

| Page | What's inside |
| --- | --- |
| [Matomo](configuration/matomo.md) | Connection keys, goals, traffic channels |
| [GA4](configuration/ga4.md) | Connection keys, service-account setup, key events, traffic channels |
| [Access log](configuration/accesslog.md) | Log path, running beside Matomo or GA4, shared vhost logs, bot traffic metrics |
| [Access](configuration/access.md) | Hiding the tiles per backend user, dashboard widget visibility, marker permissions |

| Setting | Type | Default | Effect |
| --- | --- | --- | --- |
| [`enabled`](#enabled) | boolean | `false` | Includes the site in the import |
| [`providers`](#providers) | mapping | empty | Which providers read data for the site |
| [`providers.<provider>.metrics`](#metrics) | list of strings | every metric of the provider | Which of a provider's metrics the page shows |
| [`resolution.dropQueryString`](#resolutiondropquerystring) | boolean | `true` | Strips query strings before a URL is matched to a page |
| [`resolution.keepQueryParams`](#resolutionkeepqueryparams) | list of strings | empty | Query parameters that survive `dropQueryString` |
| [`resolution.additionalHosts`](#resolutionadditionalhosts) | list of strings | empty | Extra hosts whose URLs belong to the site |
| [`retentionDays`](#retentiondays) | positive integer | `400` | How long data is kept |
| [`goals`](#goals) | list of mappings | empty | Conversion goals and key events shown as tiles |
| [`annotations.storagePid`](#annotationsstoragepid) | page uid | none | Page that manual markers are created on |
| [`annotations.automatic`](#annotationsautomatic) | boolean | `true` | Derives markers from page edits and redirects |

## `enabled`

```yaml
enabled: true
```

`page-metrics:import` skips every site where this is not `true`, and automatic markers are only derived for enabled sites. The value must be a YAML boolean.

## `providers`

```yaml
providers:
  accesslog:
    pathPattern: '/var/log/nginx/example.com-access.log*'
```

One entry per provider, keyed by its identifier: `matomo`, `ga4`, `accesslog`, or the identifier of a provider from another extension. Each provider page lists its own keys. A provider whose required keys are missing or empty is not used for the site, without an error.

## `metrics`

Set per provider, as `providers.<provider>.metrics`.

```yaml
providers:
  accesslog:
    pathPattern: '/var/log/nginx/example.com-access.log*'
    metrics:
      - machine
```

Without it, a provider contributes everything it offers. The key exists for two providers configured at once that answer the same question, which would otherwise put two tiles of the same name and different numbers side by side; [Running it alongside Matomo or GA4](configuration/accesslog.md#running-it-alongside-matomo-or-ga4) is the worked example.

- An entry is a metric identifier (`accesslog.visits`) or a group name (`audience`, `machine`). Prefer the group name: `machine` covers every bot bucket a provider offers, including ones added in a later release, where a hand-written list would not.
- It filters what is displayed, not what is imported. Every metric keeps being written, so widening the list later shows full history immediately, with no re-import.
- An entry naming a metric no installed provider offers is ignored, since provider availability is not known when the site configuration is read.
- The key must be a non-empty list of non-empty strings, otherwise the configuration fails to load. An empty list is rejected: leave the provider out instead.
- Rate metrics ("avg. time on page", "bounce rate") are not covered, they are read straight from the provider at display time.

## `resolution.dropQueryString`

```yaml
resolution:
  dropQueryString: false
```

With `true` (the default) a URL's query string is removed before the URL is matched to a page, except for the parameters in `keepQueryParams`. With `false` the full query string is kept.

## `resolution.keepQueryParams`

```yaml
resolution:
  keepQueryParams: ['tx_solr[q]', 'page']
```

Parameters kept while `dropQueryString` is `true`, written as `name` or as `name[key]` (one level of brackets). It has no effect when `dropQueryString` is `false`.

## `resolution.additionalHosts`

```yaml
resolution:
  additionalHosts: ['www.example.com']
```

URLs reported under these hosts count as belonging to the site, in addition to its `base` and each language's base; the page lookup still uses the local page tree. This is for Dev or Stage instances whose `base` differs from production: the provider (Matomo, for example) always reports the production domain, so an import on an environment with a different `base` would otherwise resolve nothing. The access log provider also uses this list to [pick its own lines from a shared log](configuration/accesslog.md#logs-shared-by-several-virtual-hosts).

## `retentionDays`

```yaml
retentionDays: 400
```

How long data is kept. Every import that ends without a failure deletes older rows permanently, so the first import after upgrading, or after lowering the value, removes what was kept before. The 90 day views compare with the 90 days before, which needs a value of at least 180.

With several sites the longest value wins, because pages, records and unresolved URLs are stored without a site. Markers an editor wrote are never deleted. A first import, and `--force`, ask the provider for this many days.

## `goals`

```yaml
goals:
  - provider: matomo
    id: 3
    label: 'Newsletter signup'
  - provider: ga4
    id: 'generate_lead'
    label: 'Lead'
```

Each entry becomes one tile. Goals are declared per site rather than discovered from the API, because which of an account's many goals an editor is meant to act on is a business question.

| Key | Type | Default | Meaning |
| --- | --- | --- | --- |
| `provider` | string, required | | Which provider the goal belongs to |
| `id` | integer or string, required | | The provider's goal id or event name: letters, digits, `_`, `.` and `-` only |
| `label` | string, required | | What the tile is called. Yours, not the provider's |
| `polarity` | string | `higher_is_better` | `higher_is_better`, `lower_is_better` or `neutral` |
| `revenue` | boolean | `false` | Adds a revenue tile. Matomo only; `true` for another provider fails to load |

The same `provider` and `id` may appear only once. The `id` is copied verbatim into the stored metric identifier, so renaming it later is a data migration. Provider details: [Matomo goals](configuration/matomo.md#goals), [GA4 key events](configuration/ga4.md#key-events).

## `annotations.storagePid`

```yaml
annotations:
  storagePid: 42
```

Names the page manual markers are created on. With it set, editors can add markers straight from the page module, see [Adding a marker](usage/page-tiles.md#add-a-marker). Without it existing markers stay visible (they are read by site, not by page), and records can still be created through **New record** on any page; who may create one is described under [Access](configuration/access.md#who-may-create-a-marker).

## `annotations.automatic`

```yaml
annotations:
  automatic: false
```

Turns off the markers `page-metrics:import` derives from page edits and new redirects, see [Automatic markers](usage/page-tiles.md#automatic-markers).
