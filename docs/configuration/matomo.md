[Docs](../README.md) › [Configuration](../configuration.md) › Matomo

# Matomo provider

Reads page views, visits, goals and traffic channels from a Matomo site through its Reporting API.

```yaml
pageMetrics:
  enabled: true
  providers:
    matomo:
      endpoint: 'https://matomo.example.com/'
      siteId: 3
      tokenAuth: '%env(MATOMO_TOKEN)%'
```

All three keys are required. If one is missing or empty, the provider is not used for the site, without an error. To show only some of its metrics, see [`providers.<provider>.metrics`](../configuration.md#metrics).

| Setting | Type | Default | Effect |
| --- | --- | --- | --- |
| [`endpoint`](#endpoint) | string | none | Base URL of the Matomo instance |
| [`siteId`](#siteid) | integer | none | Matomo's id of the tracked site |
| [`tokenAuth`](#tokenauth) | string | none | API token for that site |

## `endpoint`

```yaml
endpoint: 'https://matomo.example.com/'
```

The base URL of the Matomo instance. Requests go to its `index.php`; a trailing slash is optional.

## `siteId`

```yaml
siteId: 3
```

The numeric id of the site in Matomo.

## `tokenAuth`

```yaml
tokenAuth: '%env(MATOMO_TOKEN)%'
```

Reference an environment variable instead of writing the token into `config.yaml`.

## Goals

```yaml
pageMetrics:
  goals:
    - provider: matomo
      id: 3
      label: 'Newsletter signup'
    - provider: matomo
      id: 'ecommerceOrder'
      label: 'Orders'
      revenue: true
```

`id` is the Matomo goal id, or `ecommerceOrder` for the ecommerce order goal. `revenue: true` adds a second tile with the revenue Matomo attributes to that goal. The other keys are listed under [`goals`](../configuration.md#goals).

Each goal is stored as an ordinary metric, `matomo.goal.<id>.conversions` and, with revenue on, `matomo.goal.<id>.revenue`, so no schema change and no separate import step is involved. Conversions cost no extra request, and a site with no goals sends exactly the request it always sent ([how](../background/providers.md#matomo-goals-and-channels-in-few-requests)).

Revenue is stored in minor units (an integer count of cents) and shown with two decimals, because every value in the fact table is a plain integer and daily rows have to sum exactly. No currency symbol is shown: the currency is a setting of the Matomo site, not something the API reports per row. Put it in the goal's label if it matters ("Orders revenue (EUR)").

## Traffic channels

Every import also splits a page's visits by where they came from, shown in the visits tile's popover (see [Where visitors came from](../usage/page-tiles.md#see-where-visitors-came-from)). Nothing has to be configured for it.

| Matomo `referrerType` | Channel |
| --- | --- |
| `direct` | Direct |
| `search` | Search |
| `social` | Social |
| `website` | Referral |
| `campaign` | Campaign |

Matomo types every visit, so it never produces the `Other` channel that GA4 can. The one place the two providers genuinely disagree is an untagged paid search click: Matomo types it as plain `search`, GA4 reports it as Paid Search, which counts as `Campaign` here. This comes from Matomo's own referrer detection and no mapping can repair it, so tag ad traffic with campaign parameters if the distinction matters.

The split costs one extra HTTP request per day, whatever the size of the site ([how](../background/providers.md#matomo-goals-and-channels-in-few-requests)). A Matomo without the Referrers plugin, or a token not allowed to use segments, still imports page views and visits; the tile then carries no breakdown.
