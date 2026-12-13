<div align="center">

![Extension icon](Resources/Public/Icons/Extension.png)

# TYPO3 extension `typo3_page_metrics`

[![CI](https://github.com/konradmichalik/typo3-page-metrics/actions/workflows/tests.yml/badge.svg)](https://github.com/konradmichalik/typo3-page-metrics/actions/workflows/tests.yml)
[![License](https://poser.pugx.org/konradmichalik/typo3-page-metrics/license)](LICENSE.md)
[![Supported TYPO3 versions](https://badgen.net/badge/TYPO3/13.4%20%7C%2014.3/orange)](https://extensions.typo3.org/extension/typo3_page_metrics)

</div>

Page-level metrics inside the TYPO3 backend, from an analytics provider you
already run.

No tracking code, no third-party service, no subscription. The extension
reads your existing Matomo or GA4 data, or your web server's own access log
without any analytics service at all. It resolves every URL it reports,
through redirect chains and multilingual slugs, back to a TYPO3 page UID,
then stores per-page daily aggregates so editors can see "how is this page
doing" without leaving the backend.

![Page metrics tiles below the page title, with the period switch above them](docs/images/page-tiles.png)

> [!WARNING]
> This extension is still in beta. Configuration, tile behaviour and APIs can
> change before a stable 1.0 release.

## ✨ Features

- URL → page UID resolution at import time, through redirect chains,
  multilingual slugs and route enhancers, so every number hangs off a page in
  the tree rather than a URL string: a record detail URL such as
  `/news/my-article` counts for the page that renders it, tiles link straight
  into the page module, a section can roll its whole subtree up into one
  figure, and URLs that resolve to no page are reported as
  [Not found pages](docs/usage/dashboard-widgets.md)
- Metric tiles right in `Web > Page`, below the page title: page views,
  visits, avg. time on page, bounce rate, a period switch (7/30/90 days),
  and a sparkline popover per tile, see [Page module tiles](docs/usage/page-tiles.md)
- Site-wide [EXT:dashboard](https://docs.typo3.org/permanent/typo3/cms-dashboard/main/en-us/)
  widgets plus a ready-made dashboard preset, see
  [Dashboard widgets](docs/usage/dashboard-widgets.md)
- Annotations, derived from TYPO3's own record history (a page edited, a
  redirect created), imported (e.g. Matomo release markers) or created by
  hand, categorised, optionally spanning days or scoped to one page, and
  marked on every sparkline, see [Annotations](docs/usage/page-tiles.md#explain-a-change-with-markers)
- Goal conversions per page, from Matomo goals or GA4 key events, as a tile
  of their own beside the traffic ones, with optional revenue, see
  [Goal tiles](docs/usage/page-tiles.md#goal-tiles)
- Bot traffic per page from the access log, folded into one tile, with AI
  chatbots and AI crawlers as tiles of their own that name the bots behind
  the number, see [Bot traffic](docs/usage/page-tiles.md#bot-traffic)
- Matomo, GA4 and your own web server access log as pluggable providers,
  extensible with your own, see
  [Registering custom tiles](docs/extending.md)

## 🔥 Installation

### Requirements

- TYPO3 13.4 or 14.3
- PHP 8.2 - 8.6
- One of the supported providers: [Matomo](docs/configuration/matomo.md),
  [GA4](docs/configuration/ga4.md) or the [access log](docs/configuration/accesslog.md)

### Composer

```bash
composer require konradmichalik/typo3-page-metrics
```

### TER

[![TER version](https://typo3-badges.dev/badge/typo3_page_metrics/version/shields.svg)](https://extensions.typo3.org/extension/typo3_page_metrics)
[![TER downloads](https://typo3-badges.dev/badge/typo3_page_metrics/downloads/shields.svg)](https://extensions.typo3.org/extension/typo3_page_metrics)

Download the zip file from [TYPO3 extension repository (TER)](https://extensions.typo3.org/extension/typo3_page_metrics).

Then configure a provider for the site, see [Configuration](#configuration).

## ⚙️ Configuration

Add to a site's `config/sites/<identifier>/config.yaml`, under `pageMetrics`.
Each provider has its own settings and setup notes:

- [Matomo](docs/configuration/matomo.md)
- [GA4](docs/configuration/ga4.md)
- [Access log](docs/configuration/accesslog.md)

`pageMetrics.retentionDays` (default 400) is how long data is kept. Every
import that ends without a failure deletes older rows, permanently, so the
first import after upgrading removes what was kept before. The 90 day views
compare with the 90 days before, which needs a value of at least 180. With
several sites the longest value wins, because pages, records and unresolved
URLs are stored without a site. Markers an editor wrote are never deleted.

Name a storage page under `pageMetrics.annotations.storagePid` and editors can
add their own markers straight from the page module, see
[Adding a marker](docs/usage/page-tiles.md#add-a-marker).

## 🚀 Quick start

Run the import (also schedulable via the TYPO3 Scheduler). The same command
imports both metrics and any annotations from a registered provider (e.g.
Matomo release markers, see [Page module tiles](docs/usage/page-tiles.md#explain-a-change-with-markers)):

```bash
vendor/bin/typo3 page-metrics:import
vendor/bin/typo3 page-metrics:import --force
```

Then open **Web → Page** and select a page in the page tree. The tiles
appear directly below the page title. See
[Page module tiles](docs/usage/page-tiles.md) for the period switch, the subpages
toggle and the sparkline popover, or
[Dashboard widgets](docs/usage/dashboard-widgets.md) for the site-wide EXT:dashboard
widgets.

## 📚 Documentation

| Page | What's inside |
| --- | --- |
| [Matomo provider](docs/configuration/matomo.md) | Site configuration, `additionalHosts` for Dev/Stage instances |
| [GA4 provider](docs/configuration/ga4.md) | Site configuration, the service-account key file, known GA4 caveats |
| [Access log provider](docs/configuration/accesslog.md) | Site configuration, what it can and cannot measure, bot/asset filtering |
| [Dashboard widgets](docs/usage/dashboard-widgets.md) | The full EXT:dashboard widget catalog, their settings and the bundled preset |
| [Page module tiles](docs/usage/page-tiles.md) | The period switch, the subpages toggle, sparkline popovers and annotations |
| [Security](docs/configuration/access.md) | Restricting tile and widget visibility per backend user group |
| [Registering custom tiles](docs/extending.md) | Contributing an additional tile via `ModifyMetricTilesEvent`, without implementing `MetricProviderInterface` |
| [Related extensions](docs/background.md) | How this compares to TYPO3 Analytics, matomo_widgets and analytics_matomo |

## 🧑‍💻 Contributing

Please have a look at [`CONTRIBUTING.md`](CONTRIBUTING.md).

## 💎 Credits

Tile icons are from [Tabler Icons](https://tabler.io/icons), MIT licensed.

## ⭐ License

GPL-2.0-or-later, see [`LICENSE.md`](LICENSE.md).
